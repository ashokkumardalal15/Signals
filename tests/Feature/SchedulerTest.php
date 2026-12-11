<?php

namespace Tests\Feature;

use App\Jobs\FetchMarketSnapshot;
use App\MarketData\TradingCalendar;
use App\Models\MarketSnapshot;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchedulerTest extends TestCase
{
    use RefreshDatabase;

    public function test_trading_calendar_skips_weekends_and_holidays(): void
    {
        config(['market.holidays' => ['2026-12-25']]);
        TradingCalendar::flush();
        $this->assertTrue(TradingCalendar::isTradingDay(Carbon::parse('2026-12-11', 'Asia/Kolkata')));  // Fri
        $this->assertFalse(TradingCalendar::isTradingDay(Carbon::parse('2026-12-12', 'Asia/Kolkata'))); // Sat
        $this->assertFalse(TradingCalendar::isTradingDay(Carbon::parse('2026-12-25', 'Asia/Kolkata'))); // holiday
    }

    public function test_intraday_jobs_are_due_only_inside_market_hours_on_trading_days(): void
    {
        $due = function (string $at) {
            $this->travelTo(Carbon::parse($at, 'Asia/Kolkata'));

            return collect(app(Schedule::class)->dueEvents($this->app))
                ->filter(fn ($e) => $e->filtersPass($this->app))
                ->map(fn ($e) => $e->description)->values()->all();
        };

        $this->assertContains('market-intraday-option_chain_nifty', $due('2026-12-11 09:15:00'));
        $this->assertContains('market-intraday-indices', $due('2026-12-11 15:30:00'));
        $this->assertNotContains('market-intraday-indices', $due('2026-12-11 09:14:00'));
        $this->assertNotContains('market-intraday-indices', $due('2026-12-11 15:31:00'));
        $this->assertSame([], array_values(array_filter($due('2026-12-12 11:00:00'), fn ($d) => str_starts_with((string) $d, 'market-')))); // Saturday: no market jobs
        $this->assertContains('news-fetch', $due('2026-12-12 11:00:00')); // news runs every day
        $this->assertContains('market-post-close-fii_dii', $due('2026-12-11 18:30:00'));
        $this->assertContains('market-post-close-events', $due('2026-12-11 18:30:00'));
        $this->assertContains('market-pre-open-gift_nifty', $due('2026-12-11 08:45:00'));
        $this->assertContains('market-intraday-activity', $due('2026-12-11 10:00:00'));
        $this->assertContains('watch-mail', $due('2026-12-11 16:00:00'));      // Friday 4 pm
        $this->assertContains('outlook-track', $due('2026-12-11 15:35:00'));
        $this->assertContains('outlook-score', $due('2026-12-11 15:05:00'));
        $this->assertNotContains('outlook-track', $due('2026-12-12 15:35:00')); // Saturday
        $this->assertNotContains('watch-mail', $due('2026-12-11 16:01:00'));
        $this->assertNotContains('watch-mail', $due('2026-12-12 16:00:00'));   // Saturday
    }

    public function test_job_stores_snapshot(): void
    {
        config(['market.force_provider' => 'fake']);

        FetchMarketSnapshot::dispatchSync('india_vix');

        $s = MarketSnapshot::sole();
        $this->assertSame('india_vix', $s->key);
        $this->assertSame('fake', $s->source);
        $this->assertArrayHasKey('last', $s->payload);
    }
}
