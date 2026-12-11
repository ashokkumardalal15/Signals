<?php

namespace App\Jobs;

use App\MarketData\MarketDataService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Fetches and stores one data block. Failures are logged, never retried. */
class FetchMarketSnapshot implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 50;

    public int $uniqueFor = 55;

    public function __construct(public string $key) {}

    public function uniqueId(): string
    {
        return $this->key;
    }

    public function handle(MarketDataService $market): void
    {
        $market->refresh($this->key);
    }
}
