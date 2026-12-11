<?php

namespace App\MarketData;

use App\Models\MarketSnapshot;
use App\Models\WatchPick;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Keeps market_snapshots small. A trading day stores ~20 MB (every block every
 * minute); only today and yesterday need all of it. For older days this keeps:
 *  - the last snapshot of each key (the day's final state), in full;
 *  - what the Backtest page reads: the last snapshot of its signal keys in each
 *    backtest window, and the first / last "indices" snapshot of the session;
 *  - one snapshot per 5 minutes of "oi_buildup" and "indices" in the session,
 *    cut down to what the Results scoring and hover charts read: prices (and
 *    buildup) of the stocks that were in the saved lists, NIFTY / BANKNIFTY.
 * Everything else of that day is deleted. Safe to run again: thinned days stay as they are.
 */
class SnapshotPruner
{
    /** Days with fewer rows than this are already thinned (or nearly empty). */
    protected const MIN_ROWS = 300;

    /** @return array{days: int, deleted: int, slimmed: int} */
    public function run(?CarbonInterface $now = null): array
    {
        $tz = config('market.timezone');
        $now ??= now($tz);
        $fullDays = max(1, (int) config('market.snapshots.full_days', 2));
        $cutoff = $now->copy()->timezone($tz)->startOfDay()->subDays($fullDays - 1);

        $dates = MarketSnapshot::where('captured_at', '<', $cutoff)
            ->groupBy(DB::raw('DATE(captured_at)'))
            ->havingRaw('COUNT(*) > ?', [self::MIN_ROWS])
            ->selectRaw('DATE(captured_at) as d')
            ->pluck('d');

        $out = ['days' => 0, 'deleted' => 0, 'slimmed' => 0];
        foreach ($dates as $d) {
            $r = $this->thinDay(Carbon::parse((string) $d, $tz));
            $out['days']++;
            $out['deleted'] += $r['deleted'];
            $out['slimmed'] += $r['slimmed'];
        }

        return $out;
    }

    /** @return array{deleted: int, slimmed: int} */
    public function thinDay(CarbonInterface $day): array
    {
        $tz = config('market.timezone');
        $date = $day->toDateString();
        $slot = max(1, (int) config('market.snapshots.slot_minutes', 5));
        $btTimes = (array) config('market.backtest.times', ['15:00', '15:20']);
        $btWindow = (int) config('market.backtest.window_minutes', 10);
        $symbols = WatchPick::whereBetween('pick_date', [$day->copy()->subDays(10)->toDateString(), $date])
            ->distinct()->pluck('symbol')->flip()->all();

        $rows = MarketSnapshot::whereBetween('captured_at', [Carbon::parse($date.' 00:00:00', $tz), Carbon::parse($date.' 23:59:59', $tz)])
            ->orderBy('captured_at')->orderBy('id')
            ->get(['id', 'key', 'captured_at']);

        $full = [];
        $slim = [];
        foreach ($rows->groupBy('key') as $key => $set) {
            $t = fn ($s) => $s->captured_at->timezone($tz)->format('H:i:s');
            $full[$set->last()->id] = true;

            if (in_array($key, BacktestService::SIGNAL_KEYS, true)) {
                foreach ($btTimes as $bt) {
                    $start = Carbon::parse($date.' '.$bt, $tz)->subMinutes($btWindow)->format('H:i:s');
                    $hit = $set->filter(fn ($s) => $t($s) >= $start && $t($s) <= $bt.':59')->last();
                    if ($hit) {
                        $full[$hit->id] = true;
                    }
                }
            }

            if ($key === 'indices') {
                $session = $set->filter(fn ($s) => $t($s) >= '09:15:00' && $t($s) <= '15:40:00');
                foreach ([$session->first(), $session->last()] as $s) {
                    if ($s) {
                        $full[$s->id] = true;
                    }
                }
            }

            if (in_array($key, ['oi_buildup', 'indices'], true)) {
                $set->filter(fn ($s) => $t($s) >= '09:14:00' && $t($s) <= '15:31:00')
                    ->groupBy(function ($s) use ($tz, $slot) {
                        $c = $s->captured_at->timezone($tz);

                        return $c->format('H').':'.str_pad((string) (intdiv((int) $c->format('i'), $slot) * $slot), 2, '0', STR_PAD_LEFT);
                    })
                    ->each(function ($inSlot) use (&$slim) { $slim[$inSlot->last()->id] = true; });
            }
        }

        $slim = array_diff_key($slim, $full);
        $drop = $rows->pluck('id')->reject(fn ($id) => isset($full[$id]) || isset($slim[$id]))->values();
        foreach ($drop->chunk(500) as $chunk) {
            MarketSnapshot::whereIn('id', $chunk->all())->delete();
        }

        $slimmed = 0;
        foreach (array_chunk(array_keys($slim), 200) as $chunk) {
            foreach (MarketSnapshot::whereIn('id', $chunk)->get() as $s) {
                $p = (array) $s->payload;
                if (! empty($p['thinned'])) {
                    continue;
                }
                $s->update(['payload' => $this->slim($s->key, $p, $symbols)]);
                $slimmed++;
            }
        }

        return ['deleted' => $drop->count(), 'slimmed' => $slimmed];
    }

    /** What a 5-minute point keeps: prices / buildup of listed stocks, or the two index rows. */
    protected function slim(string $key, array $p, array $symbols): array
    {
        if ($key === 'indices') {
            $names = array_column(Outlook::INDICES, 1);

            return ['key_indices' => array_values(array_filter((array) ($p['key_indices'] ?? []), fn ($r) => in_array($r['name'] ?? null, $names, true))), 'thinned' => true];
        }

        return [
            'prices' => array_intersect_key((array) ($p['prices'] ?? []), $symbols),
            'classified' => array_values(array_filter((array) ($p['classified'] ?? []), fn ($r) => isset($symbols[$r['symbol'] ?? '']))),
            'thinned' => true,
        ];
    }
}
