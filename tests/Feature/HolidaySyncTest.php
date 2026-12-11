<?php

namespace Tests\Feature;

use App\MarketData\TradingCalendar;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HolidaySyncTest extends TestCase
{
    private function fakeNse(): void
    {
        Http::fake([
            'nse.test/api/holiday-master*' => Http::response([
                'CM' => [
                    ['tradingDate' => '25-Dec-2026', 'weekDay' => 'Friday', 'description' => 'Christmas'],
                    ['tradingDate' => '15-Aug-2026', 'weekDay' => 'Saturday', 'description' => 'Independence Day'],
                ],
                'FO' => [
                    ['tradingDate' => '25-Dec-2026', 'weekDay' => 'Friday', 'description' => 'Christmas'],
                    ['tradingDate' => '14-Sep-2026', 'weekDay' => 'Monday', 'description' => 'Ganesh Chaturthi'],
                ],
            ]),
            'nse.test/' => Http::response('ok'),
        ]);
    }

    public function test_sync_saves_nse_holidays_and_calendar_uses_them(): void
    {
        $this->fakeNse();
        $this->assertTrue(TradingCalendar::isTradingDay(Carbon::parse('2026-12-25', 'Asia/Kolkata')));

        $this->artisan('market:holidays')->expectsOutputToContain('3 NSE holidays saved (2 on weekdays)')->assertSuccessful();

        $json = json_decode(file_get_contents(config('market.holidays_file')), true);
        $this->assertSame(['2026-08-15', '2026-09-14', '2026-12-25'], array_column($json['holidays'], 'date'));
        $this->assertFalse(TradingCalendar::isTradingDay(Carbon::parse('2026-12-25', 'Asia/Kolkata')));
        $this->assertFalse(TradingCalendar::isTradingDay(Carbon::parse('2026-09-14', 'Asia/Kolkata')));
        $this->assertTrue(TradingCalendar::isTradingDay(Carbon::parse('2026-12-24', 'Asia/Kolkata')));
    }

    public function test_failed_sync_keeps_existing_list(): void
    {
        file_put_contents(config('market.holidays_file'), json_encode(['holidays' => [['date' => '2026-12-25']]]));
        Http::fake(['nse.test/*' => Http::response('denied', 403)]);

        $this->artisan('market:holidays')->assertFailed();

        $this->assertStringContainsString('2026-12-25', file_get_contents(config('market.holidays_file')));
    }

    public function test_no_intraday_jobs_on_a_synced_holiday(): void
    {
        $this->fakeNse();
        $this->artisan('market:holidays')->assertSuccessful();
        $this->travelTo(Carbon::parse('2026-12-25 11:00', 'Asia/Kolkata'));

        $due = collect(app(Schedule::class)->dueEvents($this->app))
            ->filter(fn ($e) => $e->filtersPass($this->app))
            ->map(fn ($e) => $e->description);

        $this->assertFalse($due->contains(fn ($d) => str_starts_with((string) $d, 'market-intraday-')));
    }
}
