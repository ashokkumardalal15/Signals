<?php

namespace Tests\Feature;

use App\MarketData\Outlook;
use App\Models\MarketSnapshot;
use App\Models\WatchPick;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutlookTest extends TestCase
{
    use RefreshDatabase;

    private function stock(string $sym, float $price, float $pct, float $oiPct): array
    {
        return ['symbol' => $sym, 'price' => $price, 'change_pct' => $pct, 'oi' => 100, 'oi_change' => $oiPct > 0 ? 10 : -10, 'oi_change_pct' => $oiPct,
            'buildup' => \App\MarketData\Providers\NseProvider::buildup($pct, $oiPct > 0 ? 10 : -10)];
    }

    private function chain(float $spot): array
    {
        return ['underlying' => $spot, 'expiry' => '15-Dec-2026', 'atm_strike' => 25900.0, 'pcr' => 1.3, 'max_pain' => 25900.0,
            'max_call_oi_strike' => 26000.0, 'max_put_oi_strike' => 25700.0, 'total_call_oi_change_day' => -100, 'total_put_oi_change_day' => 500,
            'max_call_oi_add_strike' => 26100.0, 'max_put_oi_add_strike' => 25800.0,
            'strikes' => [['strike' => 25900.0, 'ce_iv' => 13.0, 'pe_iv' => 13.0, 'ce_ltp' => 150.0, 'pe_ltp' => 130.0]]];
    }

    /** Store one moment's snapshots: stock prices (and optional classified rows) + NIFTY. */
    private function at(string $when, array $prices, float $nifty, array $classified = [], ?float $niftyOpen = null): void
    {
        $at = Carbon::parse($when, 'Asia/Kolkata');
        $put = fn ($key, $payload) => MarketSnapshot::create(['captured_at' => $at, 'source' => 'test', 'key' => $key, 'payload' => $payload]);
        $put('oi_buildup', ['classified' => $classified, 'prices' => $prices, 'exchange_time' => 'T']);
        $put('movers', []);
        $put('option_chain_nifty', $this->chain($nifty));
        $put('indices', ['key_indices' => [['name' => 'NIFTY 50', 'last' => $nifty, 'open' => $niftyOpen ?? $nifty]]]);
    }

    public function test_lists_and_index_levels(): void
    {
        $o = app(Outlook::class)->build([
            'oi_buildup' => ['classified' => [
                $this->stock('AAA', 100, 2.0, 10), $this->stock('BBB', 100, 0.2, 20),   // BBB: price move too small
                $this->stock('CCC', 100, 1.0, 2), $this->stock('DDD', 100, -3.0, 8),    // CCC: OI too small; DDD short buildup
                $this->stock('EEE', 100, 1.5, 15),
            ]],
            'option_chain_nifty' => $this->chain(25900),
        ]);

        $this->assertSame(['EEE', 'AAA'], array_column($o['up'], 'symbol'));
        $this->assertSame(['DDD'], array_column($o['down'], 'symbol'));
        $n = $o['indices']['NIFTY'];
        $this->assertEquals(round(25900 * 0.13 / sqrt(252)), $n['day_move']);                // ~212 points
        $this->assertEquals(25900 - $n['day_move'], $n['day_low']);
        $this->assertEquals(25620, $n['expiry_low']);                                        // spot - straddle (280)
        $this->assertSame('put_heavy', $n['tone']);
        $this->assertSame('puts', $n['oi_added']);
        $this->assertEquals(25700, $n['support']);
        $this->assertNull($o['indices']['BANKNIFTY']);
    }

    public function test_capture_then_score_at_3pm_next_trading_day_with_reasons(): void
    {
        // Friday 11 Dec 2026 close -> checked Monday 14 Dec at 15:00.
        $this->at('2026-12-11 15:31', ['AAA' => 100, 'DDD' => 200], 25900, [$this->stock('AAA', 100, 2.0, 10), $this->stock('DDD', 200, -3.0, 8)]);
        $this->travelTo(Carbon::parse('2026-12-11 15:00', 'Asia/Kolkata'));
        $this->assertSame(0, app(Outlook::class)->capture());                       // market not closed yet
        $this->travelTo(Carbon::parse('2026-12-11 15:40', 'Asia/Kolkata'));
        $this->assertSame(3, app(Outlook::class)->capture());                       // AAA, DDD, NIFTY range
        $this->assertSame(3, app(Outlook::class)->capture());                       // idempotent
        $this->assertSame(3, WatchPick::count());
        $this->assertEquals(25900, WatchPick::where('symbol', 'AAA')->first()->meta['nifty_ref']);

        $this->travelTo(Carbon::parse('2026-12-12 16:00', 'Asia/Kolkata'));        // Saturday: nothing to score
        $this->assertSame(0, app(Outlook::class)->evaluate());

        $this->at('2026-12-14 09:16', ['AAA' => 101.5, 'DDD' => 199], 26000, [], 26000);
        $this->at('2026-12-14 12:00', ['AAA' => 104, 'DDD' => 196], 26150, [], 26000);
        $this->at('2026-12-14 14:59', ['AAA' => 99, 'DDD' => 205], 26200, [$this->stock('AAA', 99, -1.0, -5)], 26000);
        $this->at('2026-12-14 15:31', ['AAA' => 98, 'DDD' => 207], 26250, [], 26000);

        $this->travelTo(Carbon::parse('2026-12-14 14:58', 'Asia/Kolkata'));
        $this->assertSame(0, app(Outlook::class)->evaluate());                      // before 3 pm
        $this->travelTo(Carbon::parse('2026-12-14 15:02', 'Asia/Kolkata'));
        $this->assertSame(3, app(Outlook::class)->evaluate());

        $a = WatchPick::where('symbol', 'AAA')->first();
        $this->assertSame('miss', $a->outcome);                                     // 99 < 100 at 3 pm
        $this->assertEquals(99, $a->next_price);
        $this->assertSame('14:59', $a->price_time);
        $this->assertEquals([101.5, 104, 99], [$a->next_open, $a->next_high, $a->next_low]);
        $this->assertEquals(-1.0, $a->next_change_pct);
        $this->assertEqualsWithDelta(1.158, $a->nifty_change_pct, 0.001);
        $codes = collect($a->why)->pluck('code')->all();
        $this->assertSame(['market_with', 'gap_up', 'gave_up', 'next_long_unwinding'], $codes);
        $this->assertNull($a->next_close);

        $d = WatchPick::where('symbol', 'DDD')->first();
        $this->assertSame('miss', $d->outcome);
        $this->assertSame(['market_against', 'gap_down', 'gave_up'], collect($d->why)->pluck('code')->all());
        $this->assertEquals(-2.5, $d->edge());                                       // down list: a rise is a loss

        $n = WatchPick::where('symbol', 'NIFTY')->first();
        $this->assertSame('miss', $n->outcome);                                     // 26200 above the range
        $this->assertSame(['above_range', 'support_held', 'resistance_broke', 'gap_up'], collect($n->why)->pluck('code')->all());

        // After the close the next-day close is added.
        $this->travelTo(Carbon::parse('2026-12-14 15:45', 'Asia/Kolkata'));
        app(Outlook::class)->evaluate();
        $this->assertEquals(98, $a->fresh()->next_close);
        $this->assertEquals(26250, $n->fresh()->next_close);

        $r = app(\App\MarketData\Results::class)->summary(app(\App\MarketData\Results::class)->picks('1w'));
        $this->assertSame(1, $r['days']);
        $this->assertSame([1, 0, 0], [$r['stock_up']['total'], $r['stock_up']['hits'], $r['stock_up']['pct']]);
        $this->assertEquals(-1.0, $r['stock_up']['avg']);
        $this->assertEquals(1.5, $r['stock_up']['at_open']);
        $this->assertEquals(-2.0, $r['stock_up']['at_close']);
        $this->assertEquals(-2.16, $r['stock_up']['vs_nifty']);
        $this->assertSame(['total' => 1, 'in_range' => 0, 'pct' => 0, 'support_held' => 1, 'support_total' => 1, 'resistance_held' => 0, 'resistance_total' => 1, 'above' => 1, 'below' => 0], $r['index']['NIFTY']);

        // Results page.
        $this->signIn();
        $this->get('/results?period=1w')->assertOk()
            ->assertSee('Results: what turned out right')->assertSee('AAA')->assertSee('DDD')
            ->assertSee('opened with a gap up (+1.50%)')->assertSee('did not hold till 3 pm')
            ->assertSee('next day: long unwinding (buyers exited)')->assertSee('resistance 26,000 was crossed')
            ->assertSee('NIFTY likely range');
        $this->get('/locale/hinglish');
        $this->get('/results?period=1w')->assertOk()->assertSee('AAA');
    }

    public function test_missing_data_and_periods(): void
    {
        WatchPick::create(['pick_date' => '2026-10-20', 'kind' => 'stock_up', 'symbol' => 'OLD', 'ref_price' => 10, 'next_price' => 11, 'next_change_pct' => 10, 'outcome' => 'hit']);
        WatchPick::create(['pick_date' => '2026-12-04', 'kind' => 'stock_up', 'symbol' => 'GAP', 'ref_price' => 10]);   // no next-day data stored
        $this->travelTo(Carbon::parse('2026-12-11 16:00', 'Asia/Kolkata'));
        app(Outlook::class)->evaluate();
        $this->assertSame('nodata', WatchPick::where('symbol', 'GAP')->first()->outcome);

        $this->signIn();
        $this->get('/results')->assertOk()->assertSee('No results yet');                          // 4 weeks: OLD is older
        $this->get('/results?period=3m')->assertOk()->assertSee('OLD')->assertDontSee('GAP');
        $this->get('/results?period=bogus')->assertOk();
    }

    public function test_short_view_page_in_all_languages(): void
    {
        config(['market.force_provider' => 'fake']);
        $this->signIn();
        foreach (['oi_buildup', 'movers', 'option_chain_nifty', 'option_chain_banknifty', 'india_vix'] as $k) {
            $this->get("/blocks/{$k}")->assertOk();
        }

        $this->get('/watch')->assertOk()
            ->assertSee('Tomorrow: what to expect')->assertSee('Expectation, not a guarantee.')
            ->assertSee('Likely range tomorrow')->assertSee('Support')->assertSee('Resistance')
            ->assertSee('Stocks showing strength (long buildup)')->assertSee('RELIANCE')->assertSee('AXISBANK')
            ->assertSee('Stocks showing weakness (short buildup)')->assertSee('DRREDDY')->assertSee('CIPLA')
            ->assertDontSee('ITC</strong>', false)                                    // +0.2% is below the price rule
            ->assertSee('Track record: building up')->assertSee('Full details');

        $this->get('/locale/hinglish');
        $this->get('/watch')->assertOk()->assertSee('Kal: kya umeed hai')->assertSee('Kal ki sambhavit range')->assertSee('Mazbooti dikhane wale shares');
        $this->get('/locale/hi');
        $this->get('/watch')->assertOk()->assertSee('कल: क्या उम्मीद है')->assertSee('मज़बूती दिखाने वाले शेयर');
    }

    public function test_command(): void
    {
        $this->artisan('market:outlook')->expectsOutputToContain('Scored 0 earlier picks')->assertExitCode(0);
    }
}
