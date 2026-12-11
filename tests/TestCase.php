<?php

namespace Tests;

use App\MarketData\TradingCalendar;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); // tests never touch the real network

        // Never read or write the real synced NSE holiday file.
        config(['market.holidays_file' => sys_get_temp_dir().'/ms-test-holidays-'.getmypid().'.json']);
        @unlink(config('market.holidays_file'));
        TradingCalendar::flush();
    }

    protected function signIn(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user;
    }

    protected function yahooChart(float $price, float $prevClose): array
    {
        $now = time();

        return ['chart' => ['result' => [[
            'meta' => ['regularMarketPrice' => $price, 'regularMarketTime' => $now, 'exchangeTimezoneName' => 'America/New_York', 'currency' => 'USD'],
            'timestamp' => [$now - 86400, $now],
            'indicators' => ['quote' => [['close' => [$prevClose, $price]]]],
        ]]]];
    }
}
