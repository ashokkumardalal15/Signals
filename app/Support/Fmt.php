<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/** Display formatting for the views (Indian digit grouping, signed changes). */
class Fmt
{
    /** 1234567.8 -> "12,34,567.80" */
    public static function num(mixed $v, int $dec = 2): string
    {
        if ($v === null || $v === '' || ! is_numeric($v)) {
            return '—';
        }
        $v = (float) $v;
        $neg = $v < 0;
        [$int, $frac] = array_pad(explode('.', number_format(abs($v), $dec, '.', '')), 2, '');
        if (strlen($int) > 3) {
            $last3 = substr($int, -3);
            $rest = substr($int, 0, -3);
            $int = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;
        }

        return ($neg ? '-' : '').$int.($dec > 0 ? '.'.$frac : '');
    }

    public static function signed(mixed $v, int $dec = 2, string $suffix = ''): string
    {
        if ($v === null || ! is_numeric($v)) {
            return '—';
        }

        return ($v > 0 ? '+' : '').self::num($v, $dec).$suffix;
    }

    /** OI / volume in lakh: 4034720 -> "40.35 L" */
    public static function lakh(mixed $v, int $dec = 2): string
    {
        if ($v === null || ! is_numeric($v)) {
            return '—';
        }
        if (abs($v) >= 1e7) {
            return self::num($v / 1e7, $dec).' Cr';
        }

        return self::num($v / 1e5, $dec).' L';
    }

    public static function signedLakh(mixed $v): string
    {
        if ($v === null || ! is_numeric($v)) {
            return '—';
        }

        return ($v > 0 ? '+' : '').self::lakh($v);
    }

    public static function dir(mixed $v): string
    {
        if ($v === null || ! is_numeric($v) || (float) $v == 0.0) {
            return 'flat';
        }

        return $v > 0 ? 'up' : 'down';
    }

    /** Coloured change with an arrow, so direction is never colour alone. */
    public static function chg(mixed $change, mixed $pct = null, int $dec = 2): HtmlString
    {
        $basis = $pct ?? $change;
        $dir = self::dir($basis);
        $arrow = ['up' => '▲', 'down' => '▼', 'flat' => '■'][$dir];
        $parts = [];
        if ($change !== null) {
            $parts[] = e(self::signed($change, $dec));
        }
        if ($pct !== null) {
            $parts[] = e(($change !== null ? '(' : '').self::signed($pct, 2, '%').($change !== null ? ')' : ''));
        }
        if (! $parts) {
            return new HtmlString('<span class="chg flat">—</span>');
        }

        return new HtmlString('<span class="chg '.$dir.'"><span class="arrow" aria-hidden="true">'.$arrow.'</span> '.implode(' ', $parts).'</span>');
    }

    /** Delta between two raw numbers, coloured. */
    public static function delta(mixed $now, mixed $before, int $dec = 0, bool $lakh = false): HtmlString
    {
        if (! is_numeric($now) || ! is_numeric($before)) {
            return new HtmlString('<span class="chg flat">—</span>');
        }
        $d = $now - $before;
        $dir = self::dir($d);
        $arrow = ['up' => '▲', 'down' => '▼', 'flat' => '■'][$dir];
        $txt = $lakh ? self::signedLakh($d) : self::signed($d, $dec);

        return new HtmlString('<span class="chg '.$dir.'"><span class="arrow" aria-hidden="true">'.$arrow.'</span> '.e($txt).'</span>');
    }
}
