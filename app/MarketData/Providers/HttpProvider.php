<?php

namespace App\MarketData\Providers;

use App\MarketData\Contracts\MarketDataProvider;
use App\MarketData\Exceptions\ProviderBlockedException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Shared HTTP plumbing: timeouts, retries on connection errors / 5xx, and a
 * "source is down" flag so one failing source does not slow the whole page.
 */
abstract class HttpProvider implements MarketDataProvider
{
    protected function http(): PendingRequest
    {
        $cfg = config('market.http');

        return Http::withUserAgent($cfg['user_agent'])
            ->accept('application/json')
            ->withHeaders(['Accept-Language' => 'en-US,en;q=0.9'])
            ->connectTimeout($cfg['connect_timeout'])
            ->timeout($cfg['timeout'])
            ->retry(
                max(1, $cfg['retries'] + 1),
                $cfg['retry_sleep_ms'],
                fn ($e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()),
                throw: false,
            );
    }

    protected function downKey(): string
    {
        return 'market:down:'.$this->name();
    }

    protected function markDown(string $reason, int $seconds): void
    {
        Cache::put($this->downKey(), $reason, $seconds);
    }

    /** @throws ProviderBlockedException */
    protected function assertUp(): void
    {
        if ($reason = Cache::get($this->downKey())) {
            throw new ProviderBlockedException($reason.' (cooling down, will retry automatically)');
        }
    }

    protected static function num(mixed $value): ?float
    {
        if ($value === null || $value === '' || $value === '-') {
            return null;
        }
        if (is_string($value)) {
            $value = str_replace([',', ' '], '', $value);
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
