<?php

namespace App\MarketData;

use App\Models\MarketSnapshot;
use App\Models\WatchPick;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * The short view: which F&O stocks showed long / short buildup today, and the
 * range the options market is pricing for NIFTY and BANKNIFTY. These are
 * mechanical readings of today's data with their own measured track record,
 * not advice and not a promise.
 */
class Outlook
{
    /** Minimum OI change (%) and price change (%) for a stock to be listed. */
    public const MIN_OI_PCT = 3.0;

    public const MIN_PRICE_PCT = 0.5;

    public const INDICES = ['NIFTY' => ['option_chain_nifty', 'NIFTY 50'], 'BANKNIFTY' => ['option_chain_banknifty', 'NIFTY BANK']];

    /**
     * @param  array<string, ?array>  $d  block payloads by key (oi_buildup, movers, option chains, india_vix)
     */
    public function build(array $d, int $top = 10): array
    {
        return [
            'up' => $this->stocks($d, 'long_buildup', $top),
            'down' => $this->stocks($d, 'short_buildup', $top),
            'indices' => collect(self::INDICES)->map(fn ($k, $sym) => $this->index($sym, $d[$k[0]] ?? null, $d['india_vix'] ?? null))->all(),
            'record' => $this->record(),
            'as_of' => $d['oi_buildup']['exchange_time'] ?? null,
        ];
    }

    /** Stocks with the given buildup, strongest OI change first, with where the price closed in its day range when known. */
    public function stocks(array $d, string $buildup, int $top = 10): array
    {
        $ranges = [];
        foreach (['fno', 'nifty', 'banknifty'] as $g) {
            foreach (['gainers', 'losers'] as $side) {
                foreach ($d['movers'][$g][$side] ?? [] as $r) {
                    $ranges[$r['symbol']] ??= $r;
                }
            }
        }

        $sign = $buildup === 'long_buildup' ? 1 : -1;

        return collect($d['oi_buildup']['classified'] ?? [])
            ->where('buildup', $buildup)
            ->filter(fn ($r) => ($r['oi_change_pct'] ?? 0) >= self::MIN_OI_PCT && $sign * ($r['change_pct'] ?? 0) >= self::MIN_PRICE_PCT)
            ->sortByDesc('oi_change_pct')->take($top)
            ->map(function ($r) use ($ranges) {
                $m = $ranges[$r['symbol']] ?? null;
                $pos = ($m && $m['high'] !== null && $m['low'] !== null && $m['high'] > $m['low'] && $m['ltp'] !== null)
                    ? round(($m['ltp'] - $m['low']) / ($m['high'] - $m['low']), 2) : null;

                return $r + ['range_pos' => $pos];
            })->values()->all();
    }

    /** Levels and the market-implied range for one index. */
    public function index(string $symbol, ?array $chain, ?array $vix): ?array
    {
        if (! $chain || empty($chain['underlying'])) {
            return null;
        }
        $spot = (float) $chain['underlying'];
        $atm = collect($chain['strikes'] ?? [])->firstWhere('strike', $chain['atm_strike']);

        // ATM implied volatility -> one-day 1-sigma move (about 2 in 3 days close inside it).
        $iv = $atm ? collect([$atm['ce_iv'] ?? null, $atm['pe_iv'] ?? null])->filter(fn ($v) => $v > 0)->avg() : null;
        $iv ??= ($symbol === 'NIFTY' ? ($vix['last'] ?? null) : null);
        $day = $iv ? round($spot * $iv / 100 / sqrt(252)) : null;

        // ATM straddle price ~ the move the market prices in until expiry.
        $straddle = ($atm && $atm['ce_ltp'] !== null && $atm['pe_ltp'] !== null) ? round($atm['ce_ltp'] + $atm['pe_ltp'], 2) : null;

        $pcr = $chain['pcr'] ?? null;
        $tone = $pcr === null ? null : ($pcr >= 1.2 ? 'put_heavy' : ($pcr <= 0.8 ? 'call_heavy' : 'balanced'));
        $callAdd = (int) ($chain['total_call_oi_change_day'] ?? 0);
        $putAdd = (int) ($chain['total_put_oi_change_day'] ?? 0);

        return [
            'symbol' => $symbol,
            'spot' => $spot,
            'expiry' => $chain['expiry'] ?? null,
            'iv' => $iv ? round($iv, 2) : null,
            'day_move' => $day,
            'day_low' => $day ? round($spot - $day) : null,
            'day_high' => $day ? round($spot + $day) : null,
            'straddle' => $straddle,
            'expiry_low' => $straddle ? round($spot - $straddle) : null,
            'expiry_high' => $straddle ? round($spot + $straddle) : null,
            'support' => $chain['max_put_oi_strike'] ?? null,
            'resistance' => $chain['max_call_oi_strike'] ?? null,
            'max_pain' => $chain['max_pain'] ?? null,
            'pcr' => $pcr,
            'tone' => $tone,
            'oi_added' => $putAdd > $callAdd ? 'puts' : ($callAdd > $putAdd ? 'calls' : null),
            'call_oi_add' => $callAdd,
            'put_oi_add' => $putAdd,
            'new_call_wall' => $chain['max_call_oi_add_strike'] ?? null,
            'new_put_wall' => $chain['max_put_oi_add_strike'] ?? null,
        ];
    }

    /** Hit rate of each list over the last $days evaluated pick dates. */
    public function record(int $days = 60): array
    {
        $out = [];
        foreach (['stock_up', 'stock_down', 'index_range'] as $kind) {
            $dates = WatchPick::where('kind', $kind)->whereIn('outcome', ['hit', 'miss'])->distinct()->orderByDesc('pick_date')->limit($days)->pluck('pick_date');
            $rows = WatchPick::where('kind', $kind)->whereIn('outcome', ['hit', 'miss'])->whereIn('pick_date', $dates)->get();
            $out[$kind] = [
                'days' => $dates->count(),
                'total' => $rows->count(),
                'hits' => $rows->where('outcome', 'hit')->count(),
                'pct' => $rows->count() ? (int) round($rows->where('outcome', 'hit')->count() / $rows->count() * 100) : null,
                'avg_next' => $rows->count() ? round($rows->avg('next_change_pct'), 2) : null,
            ];
            foreach (array_keys(self::INDICES) as $sym) {
                if ($kind === 'index_range') {
                    $r = $rows->where('symbol', $sym);
                    $out[$kind][$sym] = ['total' => $r->count(), 'hits' => $r->where('outcome', 'hit')->count()];
                }
            }
        }

        return $out;
    }

    // ------------------------------------------------------------ tracking

    /**
     * Save today's lists after the close (idempotent). Returns how many rows were saved,
     * or 0 when today is not a trading day or the market has not closed yet.
     */
    public function capture(?CarbonInterface $now = null, bool $force = false): int
    {
        $now ??= now(config('market.timezone'));
        if (! $force && (! TradingCalendar::isTradingDay($now) || $now->format('H:i') < '15:30')) {
            return 0;
        }

        $d = $this->payloads($now);
        if (! $d['oi_buildup']) {
            return 0;
        }
        $o = $this->build($d);
        $date = $now->toDateString();
        $niftyRef = collect($d['indices']['key_indices'] ?? [])->firstWhere('name', 'NIFTY 50')['last'] ?? null;
        $n = 0;
        foreach (['up' => 'stock_up', 'down' => 'stock_down'] as $list => $kind) {
            foreach ($o[$list] as $r) {
                WatchPick::updateOrCreate(['pick_date' => $date, 'kind' => $kind, 'symbol' => $r['symbol']],
                    ['ref_price' => $r['price'], 'meta' => ['change_pct' => $r['change_pct'], 'oi_change_pct' => $r['oi_change_pct'], 'range_pos' => $r['range_pos'], 'nifty_ref' => $niftyRef]]);
                $n++;
            }
        }
        foreach ($o['indices'] as $sym => $i) {
            if ($i && $i['day_low'] !== null) {
                WatchPick::updateOrCreate(['pick_date' => $date, 'kind' => 'index_range', 'symbol' => $sym],
                    ['ref_price' => $i['spot'], 'meta' => array_intersect_key($i, array_flip(['day_low', 'day_high', 'support', 'resistance', 'max_pain', 'pcr', 'expiry']))]);
                $n++;
            }
        }

        return $n;
    }

    /**
     * Score open picks once the next trading day has reached the check time
     * (market.outlook.check_at, default 15:00): price then vs the pick-day
     * close, plus that day's open / high / low so far, NIFTY over the same
     * window, and the reasons behind the result. Later runs add the close.
     */
    public function evaluate(?CarbonInterface $now = null): int
    {
        $tz = config('market.timezone');
        $now ??= now($tz);
        $checkAt = (string) config('market.outlook.check_at', '15:00');
        $n = 0;

        $open = WatchPick::where(fn ($w) => $w->whereNull('outcome')->orWhere(fn ($x) => $x->whereNull('next_close')->whereIn('outcome', ['hit', 'miss'])))
            ->orderBy('pick_date')->get();

        foreach ($open->groupBy(fn ($p) => $p->pick_date->toDateString()) as $date => $picks) {
            $next = TradingCalendar::nextTradingDay(Carbon::parse($date, $tz));
            $check = Carbon::parse($next->toDateString().' '.$checkAt, $tz);
            if ($now->lt($check)) {
                continue; // next session has not reached the check time yet
            }

            $day = $this->dayPrices($next, $check);
            $closed = $now->gte(Carbon::parse($next->toDateString().' 15:30', $tz));
            $closeDay = $closed ? $this->dayPrices($next, Carbon::parse($next->toDateString().' 23:59:59', $tz)) : null;

            foreach ($picks as $p) {
                if ($p->outcome === null) {
                    if ($this->score($p, $next, $day)) {
                        $n++;
                    } elseif ($now->gt($next->copy()->addDays(2))) {
                        $p->update(['outcome' => 'nodata', 'next_date' => $next->toDateString()]);
                    }
                }
                if ($closeDay && in_array($p->outcome, ['hit', 'miss'], true) && $p->next_close === null) {
                    $c = $p->kind === 'index_range' ? ($closeDay['index'][$p->symbol]['last'] ?? null) : ($closeDay['stocks'][$p->symbol]['last'] ?? null);
                    if ($c !== null) {
                        $p->update(['next_close' => $c]);
                    }
                }
            }
        }

        return $n;
    }

    /**
     * The latest saved lists, followed live through their next session:
     * each stock vs the pick-day close (moving as expected or against) and
     * each index vs its likely range. "progress" runs 0 → 1 from 09:15 to
     * the check time and drives how strong the colours are; after the
     * check time the prices freeze at that time ("final"). Before 09:15 the
     * lists are shown without prices ("upcoming"). Null when nothing is saved
     * or the latest lists' session is already over.
     */
    public function live(?CarbonInterface $now = null): ?array
    {
        $tz = config('market.timezone');
        $now = ($now ?? now($tz))->copy()->timezone($tz);
        $date = WatchPick::max('pick_date');
        if (! $date) {
            return null;
        }
        $date = Carbon::parse($date, $tz)->toDateString();
        $next = TradingCalendar::nextTradingDay(Carbon::parse($date, $tz));
        if ($next->toDateString() < $now->toDateString()) {
            return null;
        }

        $start = Carbon::parse($next->toDateString().' 09:15', $tz);
        $check = Carbon::parse($next->toDateString().' '.config('market.outlook.check_at', '15:00'), $tz);
        $state = $now->lt($start) ? 'upcoming' : ($now->lt($check) ? 'live' : 'final');
        $progress = match ($state) {
            'upcoming' => 0.0,
            'final' => 1.0,
            default => round($start->diffInSeconds($now) / max(1, $start->diffInSeconds($check)), 3),
        };

        $stocks = [];
        $index = [];
        $time = null;
        if ($state !== 'upcoming') {
            $until = $state === 'final' ? $check : $now;
            $from = Carbon::parse($next->toDateString().' 09:14', $tz);
            $oi = MarketSnapshot::where('key', 'oi_buildup')->whereBetween('captured_at', [$from, $until])->orderByDesc('captured_at')->first();
            $ix = MarketSnapshot::where('key', 'indices')->whereBetween('captured_at', [$from, $until])->orderByDesc('captured_at')->first();
            $stocks = array_map(fn ($v) => $v === null ? null : (float) $v, (array) ($oi?->payload['prices'] ?? []));
            foreach (self::INDICES as $sym => [, $name]) {
                $row = collect($ix?->payload['key_indices'] ?? [])->firstWhere('name', $name);
                if ($row && isset($row['last'])) {
                    $index[$sym] = ['last' => (float) $row['last'], 'high' => isset($row['high']) && $row['high'] > 0 ? (float) $row['high'] : null,
                        'low' => isset($row['low']) && $row['low'] > 0 ? (float) $row['low'] : null];
                }
            }
            $times = array_filter([$oi?->captured_at, $ix?->captured_at]);
            $time = $times ? collect($times)->max()->timezone($tz)->format('H:i') : null;
        }

        $out = ['pick_date' => $date, 'next_date' => $next->toDateString(), 'state' => $state, 'progress' => $progress, 'time' => $time,
            'check_at' => $check->format('H:i'), 'up' => [], 'down' => [], 'index' => []];

        foreach (WatchPick::whereDate('pick_date', $date)->orderBy('id')->get() as $p) {
            if ($p->kind === 'index_range') {
                $last = $index[$p->symbol]['last'] ?? null;
                $lo = $p->meta['day_low'] ?? null;
                $hi = $p->meta['day_high'] ?? null;
                $pos = ($last === null || $lo === null || $hi === null) ? null : ($last > $hi ? 'above' : ($last < $lo ? 'below' : 'inside'));
                $out['index'][] = ['symbol' => $p->symbol, 'ref' => $p->ref_price, 'last' => $last, 'low' => $lo, 'high' => $hi,
                    'day_low' => $index[$p->symbol]['low'] ?? null, 'day_high' => $index[$p->symbol]['high'] ?? null,
                    'chg' => ($last !== null && $p->ref_price) ? round(($last - $p->ref_price) / $p->ref_price * 100, 2) : null,
                    'pos' => $pos, 'ok' => $pos === null ? null : $pos === 'inside'];

                continue;
            }
            $last = $stocks[$p->symbol] ?? null;
            $edge = $last === null ? null : $p->edge($last);
            $out[$p->kind === 'stock_up' ? 'up' : 'down'][] = ['symbol' => $p->symbol, 'ref' => $p->ref_price, 'last' => $last,
                'chg' => ($last !== null && $p->ref_price) ? round(($last - $p->ref_price) / $p->ref_price * 100, 2) : null,
                'edge' => $edge, 'ok' => $edge === null ? null : $edge > 0];
        }

        foreach (['up', 'down', 'index'] as $k) {
            $known = array_filter($out[$k], fn ($r) => $r['ok'] !== null);
            $out['tally'][$k] = ['ok' => count(array_filter($known, fn ($r) => $r['ok'])), 'known' => count($known), 'total' => count($out[$k])];
        }

        return $out;
    }

    /**
     * One symbol's prices through a session (09:15–15:30) from the stored
     * minute snapshots, sampled every 5 minutes plus the last one: F&O stocks
     * from the OI snapshots' price map, NIFTY / BANKNIFTY from the indices
     * snapshots. The whole day is worked out once and cached (a minute for
     * today, a week for past days), so hovering one symbol after another is quick.
     *
     * @return list<array{0: string, 1: float}>
     */
    public function intraday(string $date, string $symbol): array
    {
        $tz = config('market.timezone');
        $today = $date === now($tz)->toDateString();
        $day = Cache::remember('intraday:'.$date, $today ? 60 : 7 * 86400, function () use ($date, $tz) {
            $from = Carbon::parse($date.' 09:14', $tz);
            $to = Carbon::parse($date.' 15:31', $tz);
            $out = [];
            $add = function (string $sym, string $t, mixed $v) use (&$out) {
                if ($v === null || ! is_numeric($v) || (float) $v <= 0) {
                    return;
                }
                $bucket = substr($t, 0, 3).str_pad((string) (intdiv((int) substr($t, 3, 2), 5) * 5), 2, '0', STR_PAD_LEFT);
                $out[$sym][$bucket] = [$t, round((float) $v, 2)]; // last value in each 5-minute slot
            };
            MarketSnapshot::where('key', 'oi_buildup')->whereBetween('captured_at', [$from, $to])->orderBy('captured_at')
                ->each(function ($s) use ($add, $tz) {
                    $t = $s->captured_at->timezone($tz)->format('H:i');
                    foreach ((array) ($s->payload['prices'] ?? []) as $sym => $v) {
                        $add((string) $sym, $t, $v);
                    }
                }, 50);
            MarketSnapshot::where('key', 'indices')->whereBetween('captured_at', [$from, $to])->orderBy('captured_at')
                ->each(function ($s) use ($add, $tz) {
                    $t = $s->captured_at->timezone($tz)->format('H:i');
                    foreach (self::INDICES as $sym => [, $name]) {
                        $add($sym, $t, collect($s->payload['key_indices'] ?? [])->firstWhere('name', $name)['last'] ?? null);
                    }
                }, 50);

            return array_map(fn ($slots) => array_values($slots), $out);
        });

        return $day[$symbol] ?? [];
    }

    /** Fill one pick from the next day's prices up to the check time. */
    protected function score(WatchPick $p, CarbonInterface $next, array $day): bool
    {
        $isIndex = $p->kind === 'index_range';
        $row = $isIndex ? ($day['index'][$p->symbol] ?? null) : ($day['stocks'][$p->symbol] ?? null);
        if (! $row || $row['last'] === null || ! $p->ref_price) {
            return false;
        }

        $ref = $p->ref_price;
        $price = $row['last'];
        $chg = round(($price - $ref) / $ref * 100, 3);
        $niftyRef = $p->meta['nifty_ref'] ?? null;
        $niftyNow = $day['index']['NIFTY']['last'] ?? null;
        $nifty = ($niftyRef && $niftyNow) ? round(($niftyNow - $niftyRef) / $niftyRef * 100, 3) : null;

        $hit = match ($p->kind) {
            'stock_up' => $price > $ref,
            'stock_down' => $price < $ref,
            default => $price >= ($p->meta['day_low'] ?? INF) && $price <= ($p->meta['day_high'] ?? -INF),
        };

        $p->update([
            'next_date' => $next->toDateString(),
            'next_open' => $row['open'], 'next_high' => $row['high'], 'next_low' => $row['low'],
            'next_price' => $price, 'price_time' => $row['time'], 'next_change_pct' => $chg,
            'nifty_change_pct' => $isIndex ? null : $nifty,
            'outcome' => $hit ? 'hit' : 'miss',
            'why' => $isIndex ? $this->indexReasons($p, $row) : $this->stockReasons($p, $row, $nifty, $hit, $day['buildup'][$p->symbol] ?? null),
        ]);

        return true;
    }

    /** Reason codes (translated in the view) for a stock pick. */
    protected function stockReasons(WatchPick $p, array $row, ?float $nifty, bool $hit, ?string $nextBuildup): array
    {
        $dir = $p->kind === 'stock_up' ? 1 : -1;
        $ref = $p->ref_price;
        $why = [];

        if ($nifty !== null && abs($nifty) >= 0.3) {
            $why[] = ['code' => $dir * $nifty > 0 ? 'market_with' : 'market_against', 'v' => $nifty];
        } elseif ($nifty !== null) {
            $why[] = ['code' => 'market_flat', 'v' => $nifty];
        }
        if ($row['open'] !== null) {
            $gap = round(($row['open'] - $ref) / $ref * 100, 2);
            if (abs($gap) >= 0.5) {
                $why[] = ['code' => $gap > 0 ? 'gap_up' : 'gap_down', 'v' => $gap];
            }
        }
        $best = $dir > 0 ? $row['high'] : $row['low'];
        $worst = $dir > 0 ? $row['low'] : $row['high'];
        if (! $hit && $best !== null && $dir * ($best - $ref) / $ref * 100 >= 0.5) {
            $why[] = ['code' => 'gave_up', 'v' => round(($best - $ref) / $ref * 100, 2)];
        }
        if ($hit && $worst !== null && -$dir * ($worst - $ref) / $ref * 100 >= 1.0) {
            $why[] = ['code' => 'recovered', 'v' => round(($worst - $ref) / $ref * 100, 2)];
        }
        if ($nextBuildup) {
            $why[] = ['code' => 'next_'.$nextBuildup];
        }

        return $why;
    }

    /** Reason codes for an index range pick. */
    protected function indexReasons(WatchPick $p, array $row): array
    {
        $m = $p->meta ?? [];
        $price = $row['last'];
        $why = [];
        if ($price < ($m['day_low'] ?? -INF)) {
            $why[] = ['code' => 'below_range', 'v' => $m['day_low']];
        } elseif ($price > ($m['day_high'] ?? INF)) {
            $why[] = ['code' => 'above_range', 'v' => $m['day_high']];
        } else {
            $why[] = ['code' => 'in_range'];
        }
        if (! empty($m['support'])) {
            $why[] = ['code' => $price < $m['support'] ? 'support_broke' : 'support_held', 'v' => $m['support']];
        }
        if (! empty($m['resistance'])) {
            $why[] = ['code' => $price > $m['resistance'] ? 'resistance_broke' : 'resistance_held', 'v' => $m['resistance']];
        }
        if ($row['open'] !== null && $p->ref_price) {
            $gap = round(($row['open'] - $p->ref_price) / $p->ref_price * 100, 2);
            if (abs($gap) >= 0.3) {
                $why[] = ['code' => $gap > 0 ? 'gap_up' : 'gap_down', 'v' => $gap];
            }
        }

        return $why;
    }

    /**
     * Prices on $day up to $until: per F&O stock (from the OI snapshots' price
     * map) and per index (from the indices snapshots): open, high, low, last,
     * time of last; plus each stock's buildup in the last snapshot.
     */
    protected function dayPrices(CarbonInterface $day, CarbonInterface $until): array
    {
        $from = Carbon::parse($day->toDateString().' 09:14', config('market.timezone'));
        $out = ['stocks' => [], 'index' => [], 'buildup' => []];
        $track = function (array &$slot, string $sym, ?float $v, string $time) {
            if ($v === null) {
                return;
            }
            $r = $slot[$sym] ?? ['open' => $v, 'high' => $v, 'low' => $v, 'last' => $v, 'time' => $time];
            $r['high'] = max($r['high'], $v);
            $r['low'] = min($r['low'], $v);
            $r['last'] = $v;
            $r['time'] = $time;
            $slot[$sym] = $r;
        };

        MarketSnapshot::where('key', 'oi_buildup')->whereBetween('captured_at', [$from, $until])->orderBy('captured_at')
            ->each(function ($s) use (&$out, $track) {
                $t = $s->captured_at->timezone(config('market.timezone'))->format('H:i');
                foreach ((array) ($s->payload['prices'] ?? []) as $sym => $v) {
                    $track($out['stocks'], (string) $sym, $v === null ? null : (float) $v, $t);
                }
                $out['buildup'] = collect($s->payload['classified'] ?? [])->pluck('buildup', 'symbol')->all();
            }, 50);

        MarketSnapshot::where('key', 'indices')->whereBetween('captured_at', [$from, $until])->orderBy('captured_at')
            ->each(function ($s) use (&$out, $track) {
                $t = $s->captured_at->timezone(config('market.timezone'))->format('H:i');
                foreach (self::INDICES as $sym => [, $name]) {
                    $row = collect($s->payload['key_indices'] ?? [])->firstWhere('name', $name);
                    if ($row) {
                        $track($out['index'], $sym, isset($row['last']) ? (float) $row['last'] : null, $t);
                        // The exchange's own open/high/low are better than our minute samples.
                        foreach (['open', 'high', 'low'] as $f) {
                            if (isset($row[$f]) && $row[$f] > 0) {
                                $out['index'][$sym][$f] = (float) $row[$f];
                            }
                        }
                    }
                }
            }, 50);

        return $out;
    }

    /** Latest stored payloads at or before $at, from that same day only. */
    protected function payloads(CarbonInterface $at): array
    {
        $out = [];
        foreach (['oi_buildup', 'movers', 'indices', 'option_chain_nifty', 'option_chain_banknifty', 'india_vix'] as $k) {
            $s = MarketSnapshot::where('key', $k)->where('captured_at', '<=', $at)
                ->where('captured_at', '>=', $at->copy()->startOfDay())
                ->orderByDesc('captured_at')->first();
            $out[$k] = $s?->payload;
        }

        return $out;
    }
}
