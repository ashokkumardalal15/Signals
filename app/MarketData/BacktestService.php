<?php

namespace App\MarketData;

use App\Models\MarketSnapshot;
use Illuminate\Support\Facades\DB;

/**
 * For each past date: the raw signal values at 15:00 and 15:20 next to the
 * next trading day's NIFTY open and close change. Built only from stored
 * snapshots; nothing is scored or recommended.
 *
 * Next-day change uses the NIFTY 50 row of the "indices" snapshots:
 *   open change  = (open  - previous close) / previous close
 *   close change = (last  - previous close) / previous close,
 * with "last" taken from the final snapshot of that day.
 */
class BacktestService
{
    public const SIGNAL_KEYS = ['futures_premium', 'option_chain_nifty', 'option_chain_banknifty', 'india_vix'];

    public const COLUMNS = ['nifty_premium', 'nifty_pcr', 'banknifty_pcr', 'india_vix', 'nifty_max_call_oi', 'nifty_max_put_oi'];

    public function rows(?int $days = null): array
    {
        $days ??= (int) config('market.backtest.days', 60);
        $from = now()->subDays($days)->startOfDay();
        $times = (array) config('market.backtest.times', ['15:00', '15:20']);
        $window = (int) config('market.backtest.window_minutes', 10);

        // Signals at each time: latest snapshot per key and date inside [T - window, T].
        $signals = [];
        foreach ($times as $t) {
            $end = $t.':59';
            $start = now()->setTimeFromTimeString($t)->subMinutes($window)->format('H:i:s');
            $ids = MarketSnapshot::query()
                ->whereIn('key', self::SIGNAL_KEYS)
                ->where('captured_at', '>=', $from)
                ->whereRaw('TIME(captured_at) BETWEEN ? AND ?', [$start, $end])
                ->groupBy('key', DB::raw('DATE(captured_at)'))
                ->selectRaw('MAX(id) as id')
                ->pluck('id');

            foreach (MarketSnapshot::whereIn('id', $ids)->get() as $snap) {
                $d = $snap->captured_at->toDateString();
                $signals[$d][$t] = ($signals[$d][$t] ?? []) + SignalExtractor::extract($snap->key, $snap->payload);
                $signals[$d][$t.'_at'] = max($signals[$d][$t.'_at'] ?? '', $snap->captured_at->format('H:i'));
            }
        }

        // NIFTY open/close per day from the first and last "indices" snapshot.
        $bounds = MarketSnapshot::query()
            ->forKey('indices')
            ->where('captured_at', '>=', $from)
            ->whereRaw("TIME(captured_at) BETWEEN '09:15:00' AND '15:40:00'")
            ->groupBy(DB::raw('DATE(captured_at)'))
            ->selectRaw('DATE(captured_at) as d, MIN(id) as first_id, MAX(id) as last_id')
            ->get();
        $snaps = MarketSnapshot::whereIn('id', $bounds->pluck('first_id')->merge($bounds->pluck('last_id')))->get()->keyBy('id');

        $nifty = [];
        foreach ($bounds as $b) {
            $first = $this->niftyRow($snaps[$b->first_id] ?? null);
            $last = $this->niftyRow($snaps[$b->last_id] ?? null);
            if (! $first || ! $last) {
                continue;
            }
            $prev = $first['prev_close'] ?: null;
            $nifty[(string) $b->d] = [
                'prev_close' => $prev,
                'open' => $first['open'],
                'close' => $last['last'],
                'close_at' => $snaps[$b->last_id]->captured_at->format('H:i'),
                'open_change_pct' => $prev && $first['open'] ? round(($first['open'] - $prev) / $prev * 100, 2) : null,
                'close_change_pct' => $prev && $last['last'] ? round(($last['last'] - $prev) / $prev * 100, 2) : null,
            ];
        }

        $dates = collect(array_keys($signals))->merge(array_keys($nifty))->unique()->sort()->values();
        $rows = [];
        foreach ($dates as $i => $d) {
            if (! isset($signals[$d])) {
                continue;
            }
            $next = $dates->slice($i + 1)->first(fn ($n) => isset($nifty[$n]));
            $rows[] = [
                'date' => $d,
                'signals' => $signals[$d],
                'next_date' => $next,
                'next' => $next ? $nifty[$next] : null,
            ];
        }

        return array_reverse($rows);
    }

    protected function niftyRow(?MarketSnapshot $snap): ?array
    {
        return collect($snap?->payload['key_indices'] ?? [])->firstWhere('name', 'NIFTY 50');
    }
}
