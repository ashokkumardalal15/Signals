<?php

namespace Tests\Feature;

use App\MarketData\BacktestService;
use App\Models\MarketSnapshot;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BacktestTest extends TestCase
{
    use RefreshDatabase;

    private function snap(string $at, string $key, array $payload): void
    {
        MarketSnapshot::create(['captured_at' => Carbon::parse($at, 'Asia/Kolkata'), 'source' => 'nse', 'key' => $key, 'payload' => $payload]);
    }

    private function nifty(float $open, float $last, float $prev): array
    {
        return ['key_indices' => [['name' => 'NIFTY 50', 'open' => $open, 'last' => $last, 'prev_close' => $prev]]];
    }

    public function test_rows_pair_1500_and_1520_signals_with_next_day_change(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 18:00', 'Asia/Kolkata'));

        // Day 1 (Wed 9 Dec)
        $this->snap('2026-12-09 14:30:00', 'option_chain_nifty', ['pcr' => 0.1]);   // outside window
        $this->snap('2026-12-09 14:58:00', 'option_chain_nifty', ['pcr' => 0.90, 'max_call_oi_strike' => 26000]);
        $this->snap('2026-12-09 15:00:00', 'india_vix', ['last' => 14.2]);
        $this->snap('2026-12-09 15:19:00', 'option_chain_nifty', ['pcr' => 0.95]);
        $this->snap('2026-12-09 15:20:00', 'futures_premium', ['nifty' => ['premium' => 80.5, 'spot' => 25700]]);
        $this->snap('2026-12-09 09:16:00', 'indices', $this->nifty(25600, 25610, 25500));
        $this->snap('2026-12-09 15:30:00', 'indices', $this->nifty(25600, 25700, 25500));
        // Day 2 (Thu 10 Dec): open 25750 vs prev close 25700 => +0.19%; close 25800 => +0.39%
        $this->snap('2026-12-10 09:15:30', 'indices', $this->nifty(25750, 25760, 25700));
        $this->snap('2026-12-10 15:29:00', 'indices', $this->nifty(25750, 25800, 25700));
        $this->snap('2026-12-10 15:00:00', 'option_chain_nifty', ['pcr' => 1.10]);

        $rows = app(BacktestService::class)->rows(30);

        $this->assertCount(2, $rows);
        [$latest, $day1] = $rows;
        $this->assertSame('2026-12-10', $latest['date']);
        $this->assertNull($latest['next']);

        $this->assertSame('2026-12-09', $day1['date']);
        $this->assertSame(0.90, $day1['signals']['15:00']['nifty_pcr']);
        $this->assertSame(14.2, $day1['signals']['15:00']['india_vix']);
        $this->assertSame(0.95, $day1['signals']['15:20']['nifty_pcr']);
        $this->assertSame(80.5, $day1['signals']['15:20']['nifty_premium']);
        $this->assertSame('2026-12-10', $day1['next_date']);
        $this->assertSame(0.19, $day1['next']['open_change_pct']);
        $this->assertSame(0.39, $day1['next']['close_change_pct']);
    }

    public function test_backtest_page_loads_with_and_without_data(): void
    {
        $this->signIn();
        $this->get('/backtest')->assertOk()->assertSee('No history yet');

        $this->snap(now()->subDay()->format('Y-m-d').' 15:00:00', 'option_chain_nifty', ['pcr' => 0.876]);
        $this->get('/backtest')->assertOk()->assertSee('0.88')->assertSee('Pending next session');
    }
}
