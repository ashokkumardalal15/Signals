<?php

namespace App\MarketData;

/**
 * Turns per-strike option rows into the dashboard summary. Raw figures only,
 * no interpretation.
 *
 * Each row: strike, ce_oi, pe_oi, ce_chg_oi, pe_chg_oi, ce_ltp, pe_ltp,
 * ce_iv, pe_iv, ce_vol, pe_vol.
 */
class OptionChainSummary
{
    public static function build(string $symbol, string $expiry, float $underlying, array $rows, int $around = 8, ?string $exchangeTime = null): array
    {
        $rows = array_values(array_filter($rows, fn ($r) => isset($r['strike'])));
        usort($rows, fn ($a, $b) => $a['strike'] <=> $b['strike']);

        $totCe = $totPe = $chgCe = $chgPe = $volCe = $volPe = 0.0;
        $maxCe = $maxPe = $maxChgCe = $maxChgPe = null;

        foreach ($rows as $r) {
            $totCe += $r['ce_oi'] ?? 0;
            $totPe += $r['pe_oi'] ?? 0;
            $chgCe += $r['ce_chg_oi'] ?? 0;
            $chgPe += $r['pe_chg_oi'] ?? 0;
            $volCe += $r['ce_vol'] ?? 0;
            $volPe += $r['pe_vol'] ?? 0;
            if ($maxCe === null || ($r['ce_oi'] ?? 0) > $maxCe['ce_oi']) {
                $maxCe = $r + ['ce_oi' => 0];
            }
            if ($maxPe === null || ($r['pe_oi'] ?? 0) > $maxPe['pe_oi']) {
                $maxPe = $r + ['pe_oi' => 0];
            }
            if ($maxChgCe === null || ($r['ce_chg_oi'] ?? 0) > $maxChgCe['ce_chg_oi']) {
                $maxChgCe = $r + ['ce_chg_oi' => 0];
            }
            if ($maxChgPe === null || ($r['pe_chg_oi'] ?? 0) > $maxChgPe['pe_chg_oi']) {
                $maxChgPe = $r + ['pe_chg_oi' => 0];
            }
        }

        // ATM = strike closest to the underlying.
        $atmIndex = 0;
        foreach ($rows as $i => $r) {
            if (abs($r['strike'] - $underlying) < abs($rows[$atmIndex]['strike'] - $underlying)) {
                $atmIndex = $i;
            }
        }

        $table = array_slice($rows, max(0, $atmIndex - $around), $around * 2 + 1);

        return [
            'symbol' => $symbol,
            'expiry' => $expiry,
            'underlying' => round($underlying, 2),
            'atm_strike' => $rows[$atmIndex]['strike'] ?? null,
            'total_call_oi' => (int) $totCe,
            'total_put_oi' => (int) $totPe,
            'pcr' => $totCe > 0 ? round($totPe / $totCe, 3) : null,
            'total_call_oi_change_day' => (int) $chgCe,
            'total_put_oi_change_day' => (int) $chgPe,
            'total_call_volume' => (int) $volCe,
            'total_put_volume' => (int) $volPe,
            'max_call_oi_strike' => $maxCe['strike'] ?? null,
            'max_call_oi' => (int) ($maxCe['ce_oi'] ?? 0),
            'max_put_oi_strike' => $maxPe['strike'] ?? null,
            'max_put_oi' => (int) ($maxPe['pe_oi'] ?? 0),
            'max_call_oi_add_strike' => $maxChgCe['strike'] ?? null,
            'max_put_oi_add_strike' => $maxChgPe['strike'] ?? null,
            'max_pain' => self::maxPain($rows),
            'strikes' => array_values($table),
            'strike_count' => count($rows),
            'exchange_time' => $exchangeTime,
        ];
    }

    /** Strike at which option writers' total payout to holders is lowest. */
    public static function maxPain(array $rows): ?float
    {
        $best = null;
        $bestPain = INF;
        foreach ($rows as $k) {
            $pain = 0.0;
            foreach ($rows as $s) {
                $pain += ($s['ce_oi'] ?? 0) * max(0, $k['strike'] - $s['strike'])
                    + ($s['pe_oi'] ?? 0) * max(0, $s['strike'] - $k['strike']);
            }
            if ($pain < $bestPain) {
                $bestPain = $pain;
                $best = $k['strike'];
            }
        }

        return $best;
    }
}
