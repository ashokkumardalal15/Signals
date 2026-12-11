<?php

namespace App\Support;

use App\Models\WatchPick;

/** Reason codes saved on a scored reading (watch_picks.why), as words: full text and one short phrase. */
class Why
{
    /** @param array{code: string, v?: mixed} $w */
    public static function text(array $w): string
    {
        $v = $w['v'] ?? null;
        $n = fn ($x, $d = 2) => Fmt::signed($x, $d, '%');
        return match ($w['code']) {
            'market_with' => __('NIFTY moved the same way (:v)', ['v' => $n($v)]),
            'market_against' => __('NIFTY moved the other way (:v)', ['v' => $n($v)]),
            'market_flat' => __('NIFTY was flat (:v)', ['v' => $n($v)]),
            'gap_up' => __('opened with a gap up (:v)', ['v' => $n($v)]),
            'gap_down' => __('opened with a gap down (:v)', ['v' => $n($v)]),
            'gave_up' => __('moved the right way (up to :v) but did not hold till 3 pm', ['v' => $n($v)]),
            'recovered' => __('went against first (:v) and then recovered', ['v' => $n($v)]),
            'next_long_buildup' => __('next day: long buildup (buyers added more)'),
            'next_short_buildup' => __('next day: short buildup (sellers added more)'),
            'next_short_covering' => __('next day: short covering (sellers exited)'),
            'next_long_unwinding' => __('next day: long unwinding (buyers exited)'),
            'in_range' => __('stayed inside the range'),
            'above_range' => __('went above the range (:v)', ['v' => Fmt::num($v, 0)]),
            'below_range' => __('fell below the range (:v)', ['v' => Fmt::num($v, 0)]),
            'support_held' => __('support :v held', ['v' => Fmt::num($v, 0)]),
            'support_broke' => __('support :v broke', ['v' => Fmt::num($v, 0)]),
            'resistance_held' => __('resistance :v held', ['v' => Fmt::num($v, 0)]),
            'resistance_broke' => __('resistance :v was crossed', ['v' => Fmt::num($v, 0)]),
            default => $w['code'],
        };
    }

    /** The one reason that explains the result best, for a table cell. */
    public static function short(WatchPick $p): string
    {
        $codes = collect($p->why ?? [])->keyBy('code');
        foreach (['gave_up', 'recovered', 'above_range', 'below_range', 'gap_up', 'gap_down', 'market_against', 'market_with', 'in_range', 'market_flat'] as $c) {
            if ($w = $codes->get($c)) {
                $v = $w['v'] ?? null;
                return match ($c) {
                    'gave_up' => __('rose, then gave it up'),
                    'recovered' => __('dipped first, then recovered'),
                    'above_range' => __('went above the range'),
                    'below_range' => __('fell below the range'),
                    'gap_up' => __('gap up :v', ['v' => Fmt::signed($v, 1, '%')]),
                    'gap_down' => __('gap down :v', ['v' => Fmt::signed($v, 1, '%')]),
                    'market_against' => __('NIFTY went the other way'),
                    'market_with' => __('NIFTY moved with it'),
                    'in_range' => __('stayed inside the range'),
                    'market_flat' => __('NIFTY flat'),
                };
            }
        }
        return '';
    }
}
