<?php

namespace App\MarketData;

use App\Models\WatchPick;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * How the short view's readings turned out: per list, hit rate and the move
 * in the expected direction at the next day's check time (3 pm), next open
 * and close, against NIFTY, and split by where the stock closed in its range.
 */
class Results
{
    public const PERIODS = ['1w' => 7, '2w' => 14, '4w' => 28, '3m' => 91, '6m' => 182, '1y' => 365];

    public static function from(string $period, ?CarbonInterface $today = null): CarbonInterface
    {
        $days = self::PERIODS[$period] ?? self::PERIODS['4w'];

        return ($today ?? now(config('market.timezone')))->copy()->startOfDay()->subDays($days);
    }

    /** @return Collection<int, WatchPick> scored picks in the period */
    public function picks(string $period): Collection
    {
        return WatchPick::where('pick_date', '>=', self::from($period)->toDateString())
            ->whereIn('outcome', ['hit', 'miss'])
            ->orderByDesc('pick_date')->orderBy('kind')->orderBy('id')->get();
    }

    public function summary(Collection $picks): array
    {
        return [
            'stock_up' => $this->stocks($picks->where('kind', 'stock_up')),
            'stock_down' => $this->stocks($picks->where('kind', 'stock_down')),
            'index' => collect(array_keys(Outlook::INDICES))->mapWithKeys(fn ($s) => [$s => $this->index($picks->where('kind', 'index_range')->where('symbol', $s))])->all(),
            'days' => $picks->pluck('pick_date')->map->toDateString()->unique()->count(),
        ];
    }

    /**
     * Data for the charts: per day (per week past 40 days, per month past 130),
     * how many readings were right in each list, the money move in the expected
     * direction (₹ on ₹10,000 per stock reading) and its running total; plus the
     * stocks listed most often with their right / wrong counts.
     */
    public function charts(Collection $picks): array
    {
        $tz = config('market.timezone');
        $dayCount = $picks->pluck('pick_date')->map->toDateString()->unique()->count();
        $bucket = $dayCount > 130 ? 'month' : ($dayCount > 40 ? 'week' : 'day');
        $keyOf = fn (WatchPick $p) => match ($bucket) {
            'month' => $p->pick_date->copy()->startOfMonth()->toDateString(),
            'week' => $p->pick_date->copy()->startOfWeek()->toDateString(),
            default => $p->pick_date->toDateString(),
        };
        $rate = function (Collection $set) {
            $n = $set->count();

            return ['pct' => $n ? round($set->where('outcome', 'hit')->count() / $n * 100, 1) : null, 'hits' => $set->where('outcome', 'hit')->count(), 'n' => $n];
        };

        $points = [];
        $cum = 0.0;
        foreach ($picks->groupBy($keyOf)->sortKeys() as $key => $set) {
            $d = \Carbon\Carbon::parse($key, $tz);
            $stocks = $set->whereIn('kind', ['stock_up', 'stock_down']);
            $pnl = round($stocks->sum(fn (WatchPick $p) => (float) ($p->edge() ?? 0)) * 100, 0);
            $cum += $pnl;
            $points[] = [
                'key' => $key,
                'label' => match ($bucket) {
                    'month' => $d->translatedFormat('M Y'),
                    'week' => $d->translatedFormat('d M'),
                    default => $d->translatedFormat('d M'),
                },
                'up' => $rate($set->where('kind', 'stock_up')),
                'down' => $rate($set->where('kind', 'stock_down')),
                'index' => $rate($set->where('kind', 'index_range')),
                'pnl' => $stocks->isEmpty() ? null : $pnl,
                'cum' => round($cum, 0),
                'readings' => $stocks->count(),
            ];
        }

        $symbols = $picks->whereIn('kind', ['stock_up', 'stock_down'])->groupBy('symbol')
            ->map(fn (Collection $s, $sym) => ['symbol' => (string) $sym, 'right' => $s->where('outcome', 'hit')->count(), 'wrong' => $s->where('outcome', 'miss')->count(),
                'avg' => round((float) $s->avg(fn (WatchPick $p) => $p->edge() ?? 0), 2)])
            ->sortByDesc(fn ($r) => [$r['right'] + $r['wrong'], $r['right']])->take(10)->values()->all();

        $idx = $picks->where('kind', 'index_range');

        return [
            'bucket' => $bucket,
            'points' => $points,
            'symbols' => $symbols,
            'meters' => [
                'up' => $rate($picks->where('kind', 'stock_up')),
                'down' => $rate($picks->where('kind', 'stock_down')),
                'index' => $rate($idx),
            ],
        ];
    }

    protected function stocks(Collection $p): array
    {
        $edges = $p->map(fn (WatchPick $x) => $x->edge())->filter(fn ($v) => $v !== null)->values();
        $avg = fn (Collection $c) => $c->isEmpty() ? null : round($c->avg(), 2);
        $pctOf = fn (Collection $set) => $set->count() ? (int) round($set->where('outcome', 'hit')->count() / $set->count() * 100) : null;
        $best = $p->sortByDesc(fn ($x) => $x->edge())->first();
        $worst = $p->sortBy(fn ($x) => $x->edge())->first();

        $vsNifty = $p->filter(fn ($x) => $x->nifty_change_pct !== null && $x->edge() !== null)
            ->map(fn ($x) => $x->edge() - ($x->kind === 'stock_up' ? 1 : -1) * $x->nifty_change_pct);

        $near = $p->filter(fn ($x) => ($x->meta['range_pos'] ?? null) !== null && ($x->kind === 'stock_up' ? $x->meta['range_pos'] >= 0.75 : $x->meta['range_pos'] <= 0.25));
        $other = $p->diff($near);

        return [
            'total' => $p->count(),
            'hits' => $p->where('outcome', 'hit')->count(),
            'pct' => $pctOf($p),
            'avg' => $avg($edges),
            'sum' => $edges->isEmpty() ? null : round($edges->sum(), 2),
            'avg_win' => $avg($edges->filter(fn ($v) => $v > 0)),
            'avg_loss' => $avg($edges->filter(fn ($v) => $v <= 0)),
            'best' => $best ? ['symbol' => $best->symbol, 'date' => $best->pick_date, 'edge' => $best->edge()] : null,
            'worst' => $worst ? ['symbol' => $worst->symbol, 'date' => $worst->pick_date, 'edge' => $worst->edge()] : null,
            'at_open' => $avg($p->map(fn ($x) => $x->edge($x->next_open))->filter(fn ($v) => $v !== null)),
            'at_check' => $avg($edges),
            'at_close' => $avg($p->map(fn ($x) => $x->edge($x->next_close))->filter(fn ($v) => $v !== null)),
            'vs_nifty' => $avg($vsNifty),
            'near_extreme' => ['total' => $near->count(), 'pct' => $pctOf($near), 'avg' => $avg($near->map->edge())],
            'others' => ['total' => $other->count(), 'pct' => $pctOf($other), 'avg' => $avg($other->map->edge())],
        ];
    }

    protected function index(Collection $p): array
    {
        $why = fn (string $code) => $p->filter(fn ($x) => collect($x->why ?? [])->contains('code', $code))->count();

        return [
            'total' => $p->count(),
            'in_range' => $p->where('outcome', 'hit')->count(),
            'pct' => $p->count() ? (int) round($p->where('outcome', 'hit')->count() / $p->count() * 100) : null,
            'support_held' => $why('support_held'),
            'support_total' => $why('support_held') + $why('support_broke'),
            'resistance_held' => $why('resistance_held'),
            'resistance_total' => $why('resistance_held') + $why('resistance_broke'),
            'above' => $why('above_range'),
            'below' => $why('below_range'),
        ];
    }
}
