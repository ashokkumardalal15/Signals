<?php

namespace App\MarketData;

use App\News\StockNewsLinker;
use Illuminate\Support\Collection;

/**
 * Everything the "Next-day watch" page and the daily e-mail show: stored
 * blocks, one-glance facts and stocks named in recent news. Facts only,
 * no forecasts.
 */
class WatchSummary
{
    public const KEYS = [
        'gift_nifty', 'us_markets', 'asia_markets', 'commodities_fx', 'fii_dii', 'india_vix',
        'indices', 'movers', 'oi_buildup', 'futures_premium', 'option_chain_nifty', 'option_chain_banknifty',
        'activity', 'events', 'deals',
    ];

    public function __construct(protected MarketDataService $market, protected StockNewsLinker $linker) {}

    /**
     * @param  bool  $refresh  fetch blocks older than the cache TTL first (used by the e-mail)
     * @return array{blocks: Collection, summary: array, newsStocks: Collection}
     */
    public function build(bool $refresh = false): array
    {
        $blocks = collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => $refresh ? $this->market->block($k) : $this->market->storedBlock($k)]);

        // Today's % change by symbol from the movers and OI blocks, to show next to news.
        $changes = [];
        $movers = $blocks['movers']->data() ?? [];
        foreach (['nifty', 'banknifty', 'fno'] as $g) {
            foreach (['gainers', 'losers'] as $side) {
                foreach ($movers[$g][$side] ?? [] as $r) {
                    $changes[$r['symbol']] = $r['change_pct'];
                }
            }
        }
        $oi = $blocks['oi_buildup']->data() ?? [];
        foreach (array_merge($oi['oi_up'] ?? [], $oi['oi_down'] ?? []) as $r) {
            $changes[$r['symbol']] ??= $r['change_pct'];
        }

        return [
            'blocks' => $blocks,
            'summary' => $this->summary($blocks->map->data()->all()),
            'newsStocks' => $this->linker->recent($changes),
        ];
    }

    /** One-glance facts from the stored blocks (null where a block has no data yet). */
    public function summary(array $d): array
    {
        $tz = config('market.timezone');
        $next = TradingCalendar::nextTradingDay();
        $skipped = (int) now($tz)->startOfDay()->diffInDays($next) - 1;

        $nifty = collect($d['indices']['key_indices'] ?? [])->firstWhere('name', 'NIFTY 50');
        $bank = collect($d['indices']['key_indices'] ?? [])->firstWhere('name', 'NIFTY BANK');
        $gift = $d['gift_nifty'] ?? null;
        $us = collect($d['us_markets']['items'] ?? [])->keyBy('symbol');

        $events = collect($d['events']['upcoming'] ?? [])->where('date', $next->format('d-M-Y'))->pluck('symbol')->all();

        return [
            'next_day' => $next,
            'holidays_between' => max(0, $skipped),
            'nifty' => $nifty,
            'banknifty' => $bank,
            'gift' => $gift,
            'gift_vs_nifty' => ($gift['last'] ?? null) !== null && ($nifty['last'] ?? null) ? round($gift['last'] - $nifty['last'], 2) : null,
            'vix' => $d['india_vix'] ?? null,
            'fii' => $d['fii_dii']['fii']['net'] ?? null,
            'dii' => $d['fii_dii']['dii']['net'] ?? null,
            'fii_date' => $d['fii_dii']['date'] ?? null,
            'chains' => collect(['NIFTY' => 'option_chain_nifty', 'BANKNIFTY' => 'option_chain_banknifty'])
                ->map(fn ($k) => isset($d[$k]['pcr']) ? ['pcr' => $d[$k]['pcr'], 'max_pain' => $d[$k]['max_pain'] ?? null, 'expiry' => $d[$k]['expiry'] ?? null,
                    'max_call' => $d[$k]['max_call_oi_strike'] ?? null, 'max_put' => $d[$k]['max_put_oi_strike'] ?? null] : null)->all(),
            'breadth' => $d['activity']['breadth'] ?? null,
            'sp500' => $us['^GSPC'] ?? null,
            'nasdaq' => $us['^IXIC'] ?? null,
            'brent' => collect($d['commodities_fx']['items'] ?? [])->firstWhere('symbol', 'BZ=F'),
            'usdinr' => collect($d['commodities_fx']['items'] ?? [])->firstWhere('symbol', 'INR=X'),
            'events_next_day' => $events,
        ];
    }
}
