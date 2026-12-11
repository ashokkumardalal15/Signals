<?php

use App\Jobs\FetchMarketSnapshot;
use App\MarketData\MarketDataService;
use App\MarketData\Providers\NseProvider;
use App\MarketData\TradingCalendar;
use App\News\NewsService;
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

foreach ($s['pre_open_keys'] ?? [] as $key) {
    Schedule::job(new FetchMarketSnapshot($key))
        ->name("market-pre-open-{$key}")
        ->dailyAt($s['pre_open_at'])
        ->timezone($tz)
        ->when(fn () => TradingCalendar::isTradingDay());
}

// Keep the NSE holiday list current (in-process, no console window).
Schedule::call(fn () => Artisan::call('market:holidays'))
    ->name('market-holidays-sync')
    ->weeklyOn(1, '08:00')
    ->timezone($tz);

// Market news from public RSS feeds, all days (in-process, no console window).
Schedule::call(fn () => app(NewsService::class)->fetch())
    ->name('news-fetch')
    ->cron('*/'.max(1, (int) config('market.news.refresh_minutes', 10)).' * * * *')
    ->timezone($tz);
Schedule::call(fn () => app(NewsService::class)->prune())
    ->name('news-prune')
    ->dailyAt('03:00')
    ->timezone($tz);
Schedule::call(fn () => app(\App\MarketData\SnapshotPruner::class)->run())
    ->name('snapshot-prune')
    ->dailyAt('03:10')
    ->timezone($tz);

// Short-view track record: after the close, refresh closing data, score
// yesterday's lists against today's close, then save today's lists.
$track = function () {
    $market = app(MarketDataService::class);
    foreach (['oi_buildup', 'movers', 'indices', 'option_chain_nifty', 'option_chain_banknifty', 'india_vix'] as $k) {
        $market->block($k);
    }
    $o = app(\App\MarketData\Outlook::class);
    $o->evaluate();
    $o->capture();
};
// Score yesterday's lists right after the check time (3 pm) so Results are ready the same day.
Schedule::call(fn () => app(\App\MarketData\Outlook::class)->evaluate())->name('outlook-score')->dailyAt('15:05')->timezone($tz)->when(fn () => TradingCalendar::isTradingDay());
Schedule::call($track)->name('outlook-track')->dailyAt('15:35')->timezone($tz)->when(fn () => TradingCalendar::isTradingDay());
Schedule::call($track)->name('outlook-track-late')->dailyAt('18:40')->timezone($tz)->when(fn () => TradingCalendar::isTradingDay());

Artisan::command('market:outlook {--force : Save today\'s lists even before 15:30}', function (\App\MarketData\Outlook $o) {
    $e = $o->evaluate();
    $c = $o->capture(force: (bool) $this->option('force'));
    $this->info("Scored {$e} earlier picks, saved {$c} picks for today.");
})->purpose('Score earlier short-view lists and save today\'s');

// Next-day watch e-mail, Monday to Friday (in-process, no console window).
Schedule::call(fn () => app(\App\MarketData\WatchMailer::class)->send())
    ->name('watch-mail')
    ->weekdays()
    ->at(config('market.mail.at', '16:00'))
    ->timezone($tz)
    ->when(fn () => (bool) config('market.mail.enabled'));

Artisan::command('market:mail-watch {--to= : Send to this address instead of MARKET_MAIL_TO}', function (\App\MarketData\WatchMailer $mailer) {
    $r = $mailer->send($this->option('to') ?: null);
    $r['ok'] ? $this->info("Next-day watch e-mailed to {$r['to']}.") : $this->error('E-mail failed: '.$r['error']);

    return $r['ok'] ? 0 : 1;
})->purpose('E-mail the next-day watch now');

Artisan::command('market:news', function (NewsService $news) {
    $r = $news->fetch();
    $this->info("News: {$r['added']} new market items ({$r['seen']} headlines checked), {$r['translated']} translated to Hinglish.");
    foreach ($r['failed'] as $feed => $why) {
        $this->warn("  {$feed}: {$why}");
    }
})->purpose('Fetch market news from the configured RSS feeds now');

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

Artisan::command('market:prune-snapshots', function () {
    $r = app(\App\MarketData\SnapshotPruner::class)->run();
    $this->info("Thinned {$r['days']} day(s): {$r['deleted']} snapshots deleted, {$r['slimmed']} cut down to 5-minute prices.");
})->purpose('Thin market snapshots older than yesterday (runs nightly at 03:10)');
