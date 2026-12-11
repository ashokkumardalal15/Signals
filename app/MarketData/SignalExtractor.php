<?php

namespace App\MarketData;

use App\Models\MarketSnapshot;

/**
 * Flattens snapshot payloads into named raw numbers, used by the journal
 * (auto-filled signals) and the backtest view. No scoring, no advice.
 */
class SignalExtractor
{
    public const LABELS = [
        'nifty_spot' => 'NIFTY spot',
        'nifty_premium' => 'NIFTY fut premium (pts)',
        'banknifty_premium' => 'BANKNIFTY fut premium (pts)',
        'nifty_pcr' => 'NIFTY PCR',
        'nifty_max_call_oi' => 'NIFTY max call OI strike',
        'nifty_max_put_oi' => 'NIFTY max put OI strike',
        'banknifty_pcr' => 'BANKNIFTY PCR',
        'banknifty_max_call_oi' => 'BANKNIFTY max call OI strike',
        'banknifty_max_put_oi' => 'BANKNIFTY max put OI strike',
        'india_vix' => 'India VIX',
        'gift_nifty' => 'GIFT Nifty',
        'fii_net' => 'FII net (₹ Cr)',
        'dii_net' => 'DII net (₹ Cr)',
        'usd_inr' => 'USD/INR',
        'brent' => 'Brent ($)',
        'sp500_pct' => 'S&P 500 %',
        'nasdaq_pct' => 'Nasdaq %',
        'dow_pct' => 'Dow %',
    ];

    /** Keys whose values become journal/backtest signals. */
    public const SOURCE_KEYS = [
        'futures_premium', 'option_chain_nifty', 'option_chain_banknifty', 'india_vix',
        'gift_nifty', 'fii_dii', 'commodities_fx', 'us_markets',
    ];

    public static function extract(string $key, ?array $p): array
    {
        if (! $p) {
            return [];
        }
        $items = collect($p['items'] ?? [])->keyBy('symbol');

        return array_filter(match ($key) {
            'futures_premium' => [
                'nifty_spot' => $p['nifty']['spot'] ?? null,
                'nifty_premium' => $p['nifty']['premium'] ?? null,
                'banknifty_premium' => $p['banknifty']['premium'] ?? null,
            ],
            'option_chain_nifty' => [
                'nifty_pcr' => $p['pcr'] ?? null,
                'nifty_max_call_oi' => $p['max_call_oi_strike'] ?? null,
                'nifty_max_put_oi' => $p['max_put_oi_strike'] ?? null,
            ],
            'option_chain_banknifty' => [
                'banknifty_pcr' => $p['pcr'] ?? null,
                'banknifty_max_call_oi' => $p['max_call_oi_strike'] ?? null,
                'banknifty_max_put_oi' => $p['max_put_oi_strike'] ?? null,
            ],
            'india_vix' => ['india_vix' => $p['last'] ?? null],
            'gift_nifty' => ['gift_nifty' => $p['last'] ?? null],
            'fii_dii' => ['fii_net' => $p['fii']['net'] ?? null, 'dii_net' => $p['dii']['net'] ?? null],
            'commodities_fx' => ['usd_inr' => $items['INR=X']['price'] ?? null, 'brent' => $items['BZ=F']['price'] ?? null],
            'us_markets' => [
                'sp500_pct' => $items['^GSPC']['change_pct'] ?? null,
                'nasdaq_pct' => $items['^IXIC']['change_pct'] ?? null,
                'dow_pct' => $items['^DJI']['change_pct'] ?? null,
            ],
            default => [],
        }, fn ($v) => $v !== null);
    }

    /**
     * Signals from the latest stored snapshot of each block.
     *
     * @return array{signals: array<string, float|int>, as_of: ?\Carbon\CarbonInterface}
     */
    public static function latest(): array
    {
        $signals = [];
        $asOf = null;
        foreach (self::SOURCE_KEYS as $key) {
            $snap = MarketSnapshot::latestFor($key);
            if (! $snap) {
                continue;
            }
            $signals += self::extract($key, $snap->payload);
            $asOf = $asOf === null || $snap->captured_at->gt($asOf) ? $snap->captured_at : $asOf;
        }

        return ['signals' => $signals, 'as_of' => $asOf];
    }
}
