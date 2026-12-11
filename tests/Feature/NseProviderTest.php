<?php

namespace Tests\Feature;

use App\MarketData\Exceptions\ProviderBlockedException;
use App\MarketData\Providers\NseProvider;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NseProviderTest extends TestCase
{
    private function chainFixture(): array
    {
        $row = fn ($k, $ceOi, $peOi) => ['strikePrice' => $k,
            'CE' => ['openInterest' => $ceOi, 'changeinOpenInterest' => 10, 'lastPrice' => 5, 'impliedVolatility' => 12, 'totalTradedVolume' => 100],
            'PE' => ['openInterest' => $peOi, 'changeinOpenInterest' => 20, 'lastPrice' => 6, 'impliedVolatility' => 13, 'totalTradedVolume' => 200]];

        return ['records' => ['timestamp' => '11-Dec-2026 11:08:58', 'underlyingValue' => 25678.5, 'data' => [
            $row(25500, 100, 900), $row(25600, 300, 500), $row(25700, 800, 200), $row(25800, 1200, 100),
        ]]];
    }

    public function test_option_chain_is_parsed_into_summary(): void
    {
        $future = now()->addDays(3)->format('d-M-Y');
        Http::fake([
            'nse.test/api/option-chain-contract-info*' => Http::response(['expiryDates' => ['01-Jan-2020', $future]]),
            'nse.test/api/option-chain-v3*' => Http::response($this->chainFixture()),
            'nse.test/' => Http::response('<html>home</html>', 200, ['Set-Cookie' => 'nsit=abc; path=/']),
        ]);

        $p = app(NseProvider::class)->fetch('option_chain_nifty');

        $this->assertSame($future, $p['expiry']);
        $this->assertSame(2400, $p['total_call_oi']);
        $this->assertSame(1700, $p['total_put_oi']);
        $this->assertEqualsWithDelta(0.708, $p['pcr'], 0.001);
        $this->assertEquals(25800, $p['max_call_oi_strike']);
        $this->assertEquals(25500, $p['max_put_oi_strike']);
        $this->assertEquals(25700, $p['atm_strike']);
        $this->assertSame(40, $p['total_call_oi_change_day']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'expiry='.urlencode($future)) || str_contains($r->url(), 'expiry='.$future));
    }

    public function test_futures_premium_fii_dii_gift_and_vix(): void
    {
        Http::fake([
            'nse.test/api/liveEquity-derivatives*' => Http::response(['timestamp' => 'T', 'data' => [
                ['instrumentType' => 'FUTIDX', 'expiryDate' => '23-Feb-2027', 'lastPrice' => 26100, 'underlyingValue' => 25675],
                ['instrumentType' => 'FUTIDX', 'expiryDate' => '29-Dec-2026', 'lastPrice' => 25768.4, 'underlyingValue' => 25674.95, 'openInterest' => 5],
            ]]),
            'nse.test/api/fiidiiTradeReact' => Http::response([
                ['buyValue' => '18962.28', 'category' => 'DII', 'date' => '10-Dec-2026', 'netValue' => '3944.39', 'sellValue' => '15017.89'],
                ['buyValue' => '19896.43', 'category' => 'FII/FPI', 'date' => '10-Dec-2026', 'netValue' => '-4985.56', 'sellValue' => '14910.87'],
            ]),
            'nse.test/api/marketStatus' => Http::response(['marketState' => [['market' => 'Capital Market', 'marketStatus' => 'Close']],
                'giftnifty' => ['LASTPRICE' => 25759, 'DAYCHANGE' => 80.5, 'PERCHANGE' => 0.31, 'EXPIRYDATE' => '29-Dec-2026', 'TIMESTMP' => 'T']]),
            'nse.test/api/allIndices' => Http::response(['timestamp' => 'T', 'advances' => 2524, 'declines' => 7029, 'data' => [
                ['index' => 'NIFTY 500', 'last' => 23000, 'advances' => '180', 'declines' => '310', 'unchanged' => '10'],
                ['index' => 'INDIA VIX', 'last' => 14.88, 'variation' => 0.36, 'percentChange' => 2.49, 'previousClose' => 14.52],
                ['index' => 'NIFTY 50', 'last' => 25681.45, 'variation' => -38, 'percentChange' => -0.15, 'open' => 25590.35, 'previousClose' => 25719.45],
            ]]),
            'nse.test/' => Http::response('ok'),
        ]);
        $nse = app(NseProvider::class);

        $f = $nse->fetch('futures_premium');
        $this->assertSame('29-Dec-2026', $f['nifty']['expiry']);
        $this->assertEqualsWithDelta(93.45, $f['nifty']['premium'], 0.001);

        $d = $nse->fetch('fii_dii');
        $this->assertSame(-4985.56, $d['fii']['net']);
        $this->assertSame(3944.39, $d['dii']['net']);
        $this->assertSame('10-Dec-2026', $d['date']);

        $this->assertSame(25759.0, $nse->fetch('gift_nifty')['last']);
        $this->assertSame(14.88, $nse->fetch('india_vix')['last']);
        $i = $nse->fetch('indices');
        $this->assertSame('NIFTY 50', $i['key_indices'][0]['name']);
        $this->assertSame(180, $i['breadth']['advances']);
        $this->assertSame('NIFTY 500', $i['breadth']['universe']);

        // allIndices served india_vix and indices from one request (raw cache).
        Http::assertSentCount(1 + 2 + 1 + 1 + 1); // home + 2 futures + fii + status + allIndices
    }

    public function test_403_after_cookie_refresh_marks_provider_blocked(): void
    {
        Http::fake(['nse.test/*' => Http::response('denied', 403)]);

        try {
            app(NseProvider::class)->fetch('fii_dii');
            $this->fail('Expected ProviderBlockedException');
        } catch (ProviderBlockedException $e) {
            $this->assertStringContainsString('403', $e->getMessage());
        }

        $this->assertNotNull(cache('market:down:nse'));
        $this->expectException(ProviderBlockedException::class);
        app(NseProvider::class)->fetch('indices');
    }
}
