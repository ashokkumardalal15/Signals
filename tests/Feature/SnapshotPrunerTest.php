<?php

namespace Tests\Feature;

use App\MarketData\SnapshotPruner;
use App\Models\MarketSnapshot;
use App\Models\WatchPick;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SnapshotPrunerTest extends TestCase
{
    use RefreshDatabase;

    private function snap(string $key, string $when, array $payload): MarketSnapshot
    {
        return MarketSnapshot::create(['key' => $key, 'source' => 'test', 'captured_at' => Carbon::parse($when, 'Asia/Kolkata'), 'payload' => $payload]);
    }

    public function test_old_days_are_thinned_and_recent_days_kept(): void
    {
        WatchPick::create(['pick_date' => '2026-12-09', 'kind' => 'stock_up', 'symbol' => 'AAA', 'ref_price' => 100]);
        $oi = ['prices' => ['AAA' => 101, 'ZZZ' => 5], 'classified' => [['symbol' => 'AAA', 'buildup' => 'long_buildup'], ['symbol' => 'ZZZ', 'buildup' => 'short_buildup']], 'oi_up' => array_fill(0, 50, 'x')];
        $ix = ['key_indices' => [['name' => 'NIFTY 50', 'last' => 26000, 'open' => 25900], ['name' => 'NIFTY BANK', 'last' => 59000], ['name' => 'NIFTY IT', 'last' => 1]]];

        // Wed 10 Dec 2026: every minute 09:15–15:40 for four keys (>300 rows).
        for ($t = Carbon::parse('2026-12-10 09:15', 'Asia/Kolkata'); $t->lte(Carbon::parse('2026-12-10 15:40', 'Asia/Kolkata')); $t->addMinute()) {
            $w = $t->format('Y-m-d H:i:s');
            $this->snap('oi_buildup', $w, $oi);
            $this->snap('indices', $w, $ix);
            $this->snap('india_vix', $w, ['last' => 14]);
            $this->snap('movers', $w, ['x' => 1]);
        }
        $this->snap('oi_buildup', '2026-12-10 18:00:00', $oi); // after-hours refresh: the day's last state
        // Today (Fri 12 Dec) and yesterday stay complete.
        for ($i = 0; $i < 400; $i++) {
            $this->snap('movers', Carbon::parse('2026-12-11 09:15', 'Asia/Kolkata')->addSeconds($i * 30)->format('Y-m-d H:i:s'), ['x' => 1]);
        }

        $r = app(SnapshotPruner::class)->run(Carbon::parse('2026-12-12 03:10', 'Asia/Kolkata'));
        $this->assertSame(1, $r['days']);

        $day = fn ($k) => MarketSnapshot::where('key', $k)->whereDate('captured_at', '2026-12-10');
        // 5-minute points 09:15..15:30 (76 slots) + the full 18:00 snapshot.
        $this->assertSame(77, $day('oi_buildup')->count());
        $slim = $day('oi_buildup')->where('captured_at', Carbon::parse('2026-12-10 09:19', 'Asia/Kolkata'))->first();
        $this->assertEquals(['prices' => ['AAA' => 101], 'classified' => [['symbol' => 'AAA', 'buildup' => 'long_buildup']], 'thinned' => true], $slim->payload);
        $this->assertArrayHasKey('ZZZ', $day('oi_buildup')->orderByDesc('captured_at')->first()->payload['prices']);

        // indices: 76 slots, first 09:15 and last 15:40 kept in full; NIFTY IT dropped from slim points.
        $this->assertSame(['NIFTY 50', 'NIFTY BANK'], array_column($day('indices')->where('captured_at', Carbon::parse('2026-12-10 10:04', 'Asia/Kolkata'))->first()->payload['key_indices'], 'name'));
        $this->assertCount(3, $day('indices')->orderBy('captured_at')->first()->payload['key_indices']);
        $this->assertTrue($day('indices')->where('captured_at', Carbon::parse('2026-12-10 15:40', 'Asia/Kolkata'))->exists());

        // india_vix: backtest windows (last at 15:00 and 15:20) + the day's last (15:40); movers: only the day's last.
        $this->assertSame(['15:00', '15:20', '15:40'], $day('india_vix')->orderBy('captured_at')->get()->map(fn ($s) => $s->captured_at->format('H:i'))->all());
        $this->assertSame(1, $day('movers')->count());
        $this->assertSame(400, MarketSnapshot::whereDate('captured_at', '2026-12-11')->count());

        // Running again changes nothing.
        $this->assertSame(['days' => 0, 'deleted' => 0, 'slimmed' => 0], app(SnapshotPruner::class)->run(Carbon::parse('2026-12-12 03:10', 'Asia/Kolkata')));
        $this->artisan('market:prune-snapshots')->assertSuccessful();
    }
}
