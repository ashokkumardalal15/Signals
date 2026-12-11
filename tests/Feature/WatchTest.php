<?php

namespace Tests\Feature;

use App\MarketData\Providers\NseProvider;
use App\Models\MarketSnapshot;
use App\Models\NewsItem;
use App\News\StockNewsLinker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WatchTest extends TestCase
{
    use RefreshDatabase;

    private function news(string $title, int $hoursAgo = 1): NewsItem
    {
        return NewsItem::create(['link_hash' => sha1($title), 'title_hash' => sha1($title), 'title' => $title, 'link' => 'https://n.test/'.md5($title),
            'source' => 'ET', 'feed' => 'f', 'region' => 'india', 'published_at' => now()->subHours($hoursAgo)]);
    }

    public function test_watch_page_renders_every_section_with_mocked_provider(): void
    {
        config(['market.force_provider' => 'fake']);
        $this->signIn();
        $this->news('Reliance shares jump after AGM');
        $this->news('Infosys wins large deal; Reliance also in focus');

        foreach (['movers', 'oi_buildup'] as $key) {
            $this->get("/blocks/{$key}")->assertOk()->assertSee(config("market.labels.{$key}"))->assertSee('Live');
        }
        $this->get('/blocks/indices')->assertOk();

        $this->get('/watch?view=full')->assertOk()
            ->assertSee('Next-day watch')->assertSee('not a forecast')
            ->assertSee('Top Gainers &amp; Losers Today', false)->assertSee('RELIANCE')->assertSee('DRREDDY')
            ->assertSee('Ex-date')->assertSee('Long buildup')->assertSee('Short buildup')->assertSee('NIFTY options: biggest OI moves')
            ->assertSee('Stocks in the news')->assertSee('Reliance shares jump after AGM')->assertSee('2 headlines')
            ->assertSee('Indian Indices &amp; Breadth', false);

        $this->get('/locale/hinglish');
        $this->get('/watch?view=full')->assertOk()->assertSee('Kal ki taiyari')->assertSee('News mein aaye shares')->assertSee('Sabse zyada badhe');
    }

    public function test_watch_page_without_data_does_not_crash(): void
    {
        $this->signIn();
        $this->get('/watch?view=full')->assertOk()->assertSee('No stored data yet')->assertSee('No stocks found in recent news');
        $this->get('/watch')->assertOk()->assertSee('Tomorrow: what to expect')->assertSee('No stock met the rule today.');
        $this->get('/logout');
    }

    public function test_guest_is_redirected(): void
    {
        $this->get('/watch')->assertRedirect('/login');
    }

    public function test_buildup_classification(): void
    {
        $this->assertSame('long_buildup', NseProvider::buildup(1.2, 500));
        $this->assertSame('short_buildup', NseProvider::buildup(-1.2, 500));
        $this->assertSame('short_covering', NseProvider::buildup(1.2, -500));
        $this->assertSame('long_unwinding', NseProvider::buildup(-1.2, -500));
        $this->assertNull(NseProvider::buildup(null, 500));
        $this->assertNull(NseProvider::buildup(1.0, 0));
    }

    public function test_nse_movers_and_oi_buildup_are_parsed(): void
    {
        $row = fn ($s, $p) => ['symbol' => $s, 'ltp' => 100 + $p, 'prev_price' => 100, 'open_price' => 100, 'high_price' => 105, 'low_price' => 95,
            'perChange' => $p, 'turnover' => '10 Cr', 'ca_ex_dt' => '-', 'ca_purpose' => '-'];
        Http::fake([
            'nse.test/api/live-analysis-variations?index=gainers' => Http::response([
                'NIFTY' => ['timestamp' => '11-Dec-2026 15:30:00', 'data' => [$row('TCS', 1.5), $row('INFY', 2.5)]],
                'BANKNIFTY' => ['data' => [$row('SBIN', 1.1)]], 'FOSec' => ['data' => [$row('PIIND', 4.0), $row('INFY', 2.5)]],
            ]),
            'nse.test/api/live-analysis-variations?index=loosers' => Http::response([
                'NIFTY' => ['data' => [$row('CIPLA', -1.0), $row('DRREDDY', -2.6)]], 'BANKNIFTY' => ['data' => []], 'FOSec' => ['data' => [$row('KARURVYSYA', -3.0)]],
            ]),
            'nse.test/api/live-analysis-oi-spurts-underlyings' => Http::response(['timestamp' => '11-Dec-2026 15:30:00', 'data' => [
                ['symbol' => 'PIIND', 'latestOI' => 120, 'prevOI' => 80, 'changeInOI' => 40, 'avgInOI' => 50.0, 'underlyingValue' => 1390],
                ['symbol' => 'KARURVYSYA', 'latestOI' => 150, 'prevOI' => 110, 'changeInOI' => 40, 'avgInOI' => 36.4, 'underlyingValue' => 323],
                ['symbol' => 'INFY', 'latestOI' => 90, 'prevOI' => 100, 'changeInOI' => -10, 'avgInOI' => -10.0, 'underlyingValue' => 1600],
                ['symbol' => 'ZZZ', 'latestOI' => 90, 'prevOI' => 80, 'changeInOI' => 10, 'avgInOI' => 12.5, 'underlyingValue' => 50],
            ]]),
            'nse.test/api/live-analysis-oi-spurts-contracts' => Http::response(['timestamp' => 'T', 'data' => [
                ['Rise-in-OI-Rise' => [
                    ['symbol' => 'NIFTY', 'identifier' => 'A', 'strikePrice' => 26000, 'optionType' => 'Call', 'expiryDate' => '15-Dec-2026', 'ltp' => 50, 'pChange' => 20, 'latestOI' => 9, 'changeInOI' => 900, 'pChangeInOI' => 30],
                    ['symbol' => 'RELIANCE', 'identifier' => 'B', 'strikePrice' => 1500, 'optionType' => 'Call', 'pChange' => 5, 'changeInOI' => 5],
                ]],
                ['Slide-in-OI-Rise' => [
                    ['symbol' => 'BANKNIFTY', 'identifier' => 'C', 'strikePrice' => 63000, 'optionType' => 'Put', 'expiryDate' => '29-Dec-2026', 'ltp' => 80, 'pChange' => -12, 'latestOI' => 9, 'changeInOI' => 700, 'pChangeInOI' => 15],
                    ['symbol' => 'NIFTY', 'identifier' => 'A', 'strikePrice' => 26000, 'optionType' => 'Call', 'pChange' => 20, 'changeInOI' => 900],
                ]],
            ]]),
            'nse.test/' => Http::response('<html>home</html>', 200, ['Set-Cookie' => 'nsit=abc; path=/']),
        ]);

        $nse = app(NseProvider::class);
        $m = $nse->fetch('movers');
        $this->assertSame(['INFY', 'TCS'], array_column($m['nifty']['gainers'], 'symbol'));      // sorted by % desc
        $this->assertSame(['DRREDDY', 'CIPLA'], array_column($m['nifty']['losers'], 'symbol'));
        $this->assertSame([], $m['banknifty']['losers']);
        $this->assertSame('11-Dec-2026 15:30:00', $m['exchange_time']);
        $this->assertNull($m['nifty']['gainers'][0]['ca_ex_date']);

        $o = $nse->fetch('oi_buildup');
        $this->assertSame(['PIIND', 'KARURVYSYA', 'ZZZ'], array_column($o['oi_up'], 'symbol'));
        $this->assertSame('long_buildup', $o['oi_up'][0]['buildup']);
        $this->assertSame('short_buildup', $o['oi_up'][1]['buildup']);
        $this->assertNull($o['oi_up'][2]['buildup']);                                            // price unknown
        $this->assertSame('short_covering', $o['oi_down'][0]['buildup']);
        $this->assertSame(['long_buildup' => 1, 'short_buildup' => 1, 'short_covering' => 1, 'long_unwinding' => 0], $o['counts']);
        $this->assertCount(1, $o['options']['NIFTY']['long_buildup']);                           // deduped by identifier
        $this->assertSame('CE', $o['options']['NIFTY']['long_buildup'][0]['type']);
        $this->assertSame('PE', $o['options']['BANKNIFTY']['short_buildup'][0]['type']);
        $this->assertArrayNotHasKey('RELIANCE', $o['options']);                                   // index options only
    }

    public function test_nse_failure_shows_unavailable_without_crashing(): void
    {
        Http::fake(['nse.test/*' => Http::response('Access Denied', 403)]);
        $this->signIn();
        $this->get('/blocks/movers')->assertOk()->assertSee('Unavailable');
        $this->assertSame(0, MarketSnapshot::count());
    }

    public function test_news_linker_matches_whole_names_case_sensitively(): void
    {
        $this->news('Reliance Industries hits record; TCS flat');
        $this->news('Titan Q3 numbers beat');
        $this->news('Eternal sunshine for markets');   // "Eternal" matches ETERNAL alias (a known limitation)
        $this->news('the reliance on imports grows');  // lower-case: no match
        $this->news('SBIN old news', 30);              // outside the window

        $r = app(StockNewsLinker::class)->recent(['RELIANCE' => 2.4, 'PIIND' => 1.0]);
        $syms = $r->pluck('symbol')->all();
        $this->assertContains('RELIANCE', $syms);
        $this->assertContains('TCS', $syms);
        $this->assertContains('TITAN', $syms);
        $this->assertNotContains('SBIN', $syms);
        $this->assertSame(1, $r->firstWhere('symbol', 'RELIANCE')['count']);
        $this->assertSame(2.4, $r->firstWhere('symbol', 'RELIANCE')['change_pct']);
    }
}
