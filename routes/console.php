<?php

use App\Jobs\FetchMarketSnapshot;
use App\MarketData\MarketDataService;
use App\MarketData\Providers\NseProvider;
use App\MarketData\TradingCalendar;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

/*
| Scheduler. Times are IST. Weekends and NSE holidays are skipped.
| Run it with Windows Task Scheduler (`php-win artisan market:tick` every
| minute, see README) or manually: `php artisan schedule:work` + `php artisan queue:work`.
*/
$tz = config('market.timezone');
$s = config('market.schedule');

foreach ($s['intraday_keys'] as $key) {
    Schedule::job(new FetchMarketSnapshot($key))
        ->name("market-intraday-{$key}")
        ->everyMinute()
        ->timezone($tz)
        // Evaluated at run time (Laravel's between() captures "now" at definition).
        ->when(fn () => TradingCalendar::isIntradayWindow());
}

foreach ($s['post_close_keys'] as $key) {
    Schedule::job(new FetchMarketSnapshot($key))
        ->name("market-post-close-{$key}")
        ->dailyAt($s['post_close_at'])
        ->timezone($tz)
        ->when(fn () => TradingCalendar::isTradingDay());
}

// Keep the NSE holiday list current (in-process, no console window).
Schedule::call(fn () => Artisan::call('market:holidays'))
    ->name('market-holidays-sync')
    ->weeklyOn(1, '08:00')
    ->timezone($tz);

// Manual fetch, synchronously: php artisan market:fetch [key]
Artisan::command('market:fetch {key?}', function (MarketDataService $market) {
    $keys = $this->argument('key') ? [$this->argument('key')] : $market->keys();
    foreach ($keys as $key) {
        $r = $market->refresh($key);
        $r->stale
            ? $this->warn("{$key}: FAILED - {$r->error}")
            : $this->info("{$key}: stored from {$r->source()} at {$r->updatedAt()}");
    }
})->purpose('Fetch market data blocks now and store snapshots');

Artisan::command('market:holidays', function (NseProvider $nse) {
    try {
        $holidays = $nse->tradingHolidays();
    } catch (Throwable $e) {
        Log::warning('market: holiday sync failed', ['error' => $e->getMessage()]);
        $this->warn('Holiday sync failed, keeping the existing list: '.$e->getMessage());

        return 1;
    }

    @mkdir(dirname(TradingCalendar::path()), 0775, true);
    file_put_contents(TradingCalendar::path(), json_encode([
        'source' => 'NSE holiday-master (CM + FO)',
        'synced_at' => now()->toIso8601String(),
        'holidays' => $holidays,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    TradingCalendar::flush();

    $weekdays = collect($holidays)->filter(fn ($h) => ! in_array($h['day'], ['Saturday', 'Sunday'], true));
    $this->info(count($holidays).' NSE holidays saved ('.$weekdays->count().' on weekdays).');
    foreach ($weekdays as $h) {
        $this->line("  {$h['date']}  {$h['day']}  {$h['description']}");
    }

    return 0;
})->purpose('Sync NSE trading holidays into storage/app/nse-holidays.json');

// One scheduler tick for Windows Task Scheduler: run due tasks, then drain the queue.
Artisan::command('market:tick', function () {
    Artisan::call('schedule:run');
    Artisan::call('queue:work', ['--stop-when-empty' => true, '--tries' => 1, '--timeout' => 60]);
})->purpose('Run the scheduler once and process queued snapshot jobs (for Task Scheduler)');
