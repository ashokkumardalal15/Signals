<?php

namespace Tests\Feature;

use App\MarketData\Outlook;
use App\MarketData\Results;
use App\Models\MarketSnapshot;
use App\Models\User;
use App\Models\WatchPick;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Live panel (saved readings through the next session), hover charts, and the Results charts. */
class LivePicksTest extends TestCase
{
    use RefreshDatabase;

    private function snap(string $when, array $prices, float $nifty): void
    {
        $at = Carbon::parse($when, 'Asia/Kolkata');
        MarketSnapshot::create(['captured_at' => $at, 'source' => 'test', 'key' => 'oi_buildup', 'payload' => ['prices' => $prices, 'classified' => []]]);
        MarketSnapshot::create(['captured_at' => $at, 'source' => 'test', 'key' => 'indices', 'payload' => ['key_indices' => [
            ['name' => 'NIFTY 50', 'last' => $nifty, 'open' => 25920, 'high' => 25990, 'low' => 25850],
        ]]]);
    }

    private function picks(): void
    {
        // Saved on Friday 11 Dec 2026 after the close; next session Monday 14 Dec.
        WatchPick::create(['pick_date' => '2026-12-11', 'kind' => 'stock_up', 'symbol' => 'AAA', 'ref_price' => 100]);
        WatchPick::create(['pick_date' => '2026-12-11', 'kind' => 'stock_up', 'symbol' => 'BBB', 'ref_price' => 200]);
        WatchPick::create(['pick_date' => '2026-12-11', 'kind' => 'stock_down', 'symbol' => 'CCC', 'ref_price' => 50]);
        WatchPick::create(['pick_date' => '2026-12-11', 'kind' => 'index_range', 'symbol' => 'NIFTY', 'ref_price' => 25900, 'meta' => ['day_low' => 25700, 'day_high' => 26100]]);
    }

    public function test_live_states_colours_and_tallies(): void
    {
        $this->picks();
        $o = app(Outlook::class);

        // Weekend: saved lists are shown without prices.
        $l = $o->live(Carbon::parse('2026-12-12 20:00', 'Asia/Kolkata'));
        $this->assertSame('upcoming', $l['state']);
        $this->assertSame('2026-12-14', $l['next_date']);
        $this->assertSame(0.0, $l['progress']);
        $this->assertNull($l['up'][0]['ok']);

        $this->snap('2026-12-14 09:20', ['AAA' => 99, 'BBB' => 205, 'CCC' => 49], 25950);
        $this->snap('2026-12-14 12:05', ['AAA' => 101, 'BBB' => 198, 'CCC' => 49.5], 26200);
        $this->snap('2026-12-14 15:10', ['AAA' => 90, 'BBB' => 190, 'CCC' => 60], 25000); // after the check time: ignored when final

        $l = $o->live(Carbon::parse('2026-12-14 12:07', 'Asia/Kolkata'));
        $this->assertSame('live', $l['state']);
        $this->assertSame('12:05', $l['time']);
        $this->assertEqualsWithDelta(0.493, $l['progress'], 0.01); // 172 of 345 minutes
        $this->assertTrue($l['up'][0]['ok']);   // AAA 101 > 100
        $this->assertFalse($l['up'][1]['ok']);  // BBB 198 < 200
        $this->assertTrue($l['down'][0]['ok']); // CCC 49.5 < 50
        $this->assertSame('above', $l['index'][0]['pos']); // 26200 > 26100
        $this->assertFalse($l['index'][0]['ok']);
        $this->assertSame(['ok' => 1, 'known' => 2, 'total' => 2], $l['tally']['up']);

        // After 15:00 the prices freeze at the check time.
        $l = $o->live(Carbon::parse('2026-12-14 15:20', 'Asia/Kolkata'));
        $this->assertSame('final', $l['state']);
        $this->assertSame(1.0, $l['progress']);
        $this->assertSame('12:05', $l['time']);
        $this->assertSame(101.0, $l['up'][0]['last']);

        // Next day without new lists: nothing to show.
        $this->assertNull($o->live(Carbon::parse('2026-12-15 10:00', 'Asia/Kolkata')));
    }

    public function test_live_panel_pages_and_endpoint(): void
    {
        $this->picks();
        $this->snap('2026-12-14 10:00', ['AAA' => 103, 'BBB' => 201, 'CCC' => 48], 25900);
        $this->travelTo(Carbon::parse('2026-12-14 10:01', 'Asia/Kolkata'));
        $user = User::factory()->create();

        $this->actingAs($user)->get('/results')->assertOk()
            ->assertSee('id="live-picks"', false)->assertSee('data-state="live"', false)
            ->assertSee('data-spark-symbol="AAA"', false)->assertSee('2 of 2 as expected');

        $this->actingAs($user)->get('/watch/live')->assertOk()->assertSee('Expectations live: Mon, 14 Dec')
            ->assertHeader('Cache-Control', 'no-store, private');

        WatchPick::query()->delete();
        $this->actingAs($user)->get('/watch/live')->assertNoContent();
    }

    public function test_intraday_hover_chart_data(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 16:00', 'Asia/Kolkata'));
        $this->snap('2026-12-14 09:16', ['AAA' => 100], 25900);
        $this->snap('2026-12-14 09:18', ['AAA' => 101], 25910); // same 5-minute slot: last one wins
        $this->snap('2026-12-14 09:21', ['AAA' => 102], 25920);
        $this->snap('2026-12-14 15:45', ['AAA' => 500], 26000);  // after the session: ignored
        $this->get('/intraday?date=2026-12-14&symbol=AAA')->assertRedirect('/login');
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/intraday?date=2026-12-14&symbol=AAA')->assertOk()
            ->assertJson(['symbol' => 'AAA', 'check_at' => '15:00', 'points' => [['09:18', 101], ['09:21', 102]]]);
        $this->actingAs($user)->getJson('/intraday?date=2026-12-14&symbol=NIFTY')->assertOk()
            ->assertJsonPath('points.0', ['09:18', 25910]);
        $this->actingAs($user)->getJson('/intraday?date=2026-12-14&symbol=ZZZ')->assertOk()->assertJsonPath('points', []);
        $this->actingAs($user)->getJson('/intraday?date=14-12-2026&symbol=AAA')->assertStatus(422);
        $this->actingAs($user)->getJson('/intraday?date=2026-12-14&symbol=<x>')->assertStatus(422);
    }

    public function test_results_charts_data_and_page(): void
    {
        $this->travelTo(Carbon::parse('2026-12-16 18:00', 'Asia/Kolkata'));
        $mk = fn ($d, $kind, $sym, $ref, $price, $hit) => WatchPick::create(['pick_date' => $d, 'kind' => $kind, 'symbol' => $sym, 'ref_price' => $ref,
            'next_date' => $d, 'next_price' => $price, 'outcome' => $hit ? 'hit' : 'miss', 'why' => [['code' => $hit ? 'market_with' : 'gave_up', 'v' => 0.5]]]);
        $mk('2026-12-14', 'stock_up', 'AAA', 100, 102, true);    // +2%
        $mk('2026-12-14', 'stock_down', 'BBB', 100, 101, false); // -1%
        $mk('2026-12-15', 'stock_up', 'AAA', 100, 99, false);    // -1%
        $mk('2026-12-15', 'index_range', 'NIFTY', 26000, 26050, true);

        $r = app(Results::class);
        $c = $r->charts($r->picks('1w'));
        $this->assertSame('day', $c['bucket']);
        $this->assertCount(2, $c['points']);
        $this->assertEquals(100, $c['points'][0]['pnl']);   // (+2 - 1)% of ₹10,000
        $this->assertEquals(-100, $c['points'][1]['pnl']);
        $this->assertEquals(0, $c['points'][1]['cum']);
        $this->assertSame(['pct' => 100.0, 'hits' => 1, 'n' => 1], $c['points'][1]['index']);
        $this->assertSame(['symbol' => 'AAA', 'right' => 1, 'wrong' => 1, 'avg' => 0.5], $c['symbols'][0]);
        $this->assertSame(50.0, $c['meters']['up']['pct']);

        $this->actingAs(User::factory()->create())->get('/results?period=1w')->assertOk()
            ->assertSee('id="results-chart-data"', false)->assertSee('data-tab="pnl"', false)
            ->assertSee('NIFTY moved with it')->assertSee('rose, then gave it up')
            ->assertSee('data-spark-date="2026-12-14"', false);
    }
}
