<?php

namespace App\MarketData;

use Carbon\CarbonInterface;

/**
 * Trading day = weekday that is not an NSE holiday.
 *
 * Holidays come from two places (merged):
 *  - storage/app/nse-holidays.json, synced from NSE by `php artisan market:holidays`
 *    (scheduled weekly), and
 *  - MARKET_HOLIDAYS in .env for any manual additions.
 */
class TradingCalendar
{
    protected static ?array $holidays = null;

    public static function path(): string
    {
        return config('market.holidays_file', storage_path('app/nse-holidays.json'));
    }

    /** @return string[] Y-m-d dates */
    public static function holidays(): array
    {
        if (static::$holidays === null) {
            $synced = [];
            if (is_file(static::path())) {
                $json = json_decode((string) file_get_contents(static::path()), true);
                $synced = array_column((array) ($json['holidays'] ?? []), 'date');
            }
            static::$holidays = array_values(array_unique(array_merge($synced, (array) config('market.holidays', []))));
        }

        return static::$holidays;
    }

    public static function flush(): void
    {
        static::$holidays = null;
    }

    public static function isTradingDay(?CarbonInterface $date = null): bool
    {
        $date = ($date ?? now())->copy()->setTimezone(config('market.timezone'));

        return $date->isWeekday() && ! in_array($date->toDateString(), static::holidays(), true);
    }

    /** Trading day and inside the intraday window (inclusive), evaluated at call time. */
    /** The next NSE trading day after the given date (default: today, IST). */
    public static function nextTradingDay(?CarbonInterface $after = null): CarbonInterface
    {
        $d = ($after ?? now(config('market.timezone')))->copy()->startOfDay()->addDay();
        for ($i = 0; $i < 15 && ! self::isTradingDay($d); $i++) {
            $d = $d->addDay();
        }

        return $d;
    }

    public static function isIntradayWindow(?CarbonInterface $at = null): bool
    {
        $at = ($at ?? now())->copy()->setTimezone(config('market.timezone'));
        $hm = $at->format('H:i');

        return static::isTradingDay($at)
            && $hm >= config('market.schedule.intraday_start')
            && $hm <= config('market.schedule.intraday_end');
    }
}
