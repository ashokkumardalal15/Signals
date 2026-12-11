<?php

namespace App\MarketData;

use App\MarketData\Exceptions\ProviderException;
use App\Models\MarketSnapshot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fetches blocks through the provider chain, stores every successful fetch
 * as a market_snapshots row, and never lets a failing source break a page.
 *
 * Caching: the latest stored snapshot is reused while younger than
 * market.cache_ttl; after a failure the block is not retried for
 * market.failure_ttl and the last good snapshot is shown as stale.
 */
class MarketDataService
{
    public function __construct(protected ProviderManager $providers) {}

    /** @return string[] */
    public function keys(): array
    {
        return array_keys(config('market.sources'));
    }

    /**
     * Fast path for the first paint: stored snapshots only, no network.
     * Blocks older than cache_ttl are flagged so the browser refreshes them
     * in parallel via /blocks/{key}.
     *
     * @return array<string, BlockResult>
     */
    public function stored(): array
    {
        $out = [];
        foreach ($this->keys() as $key) {
            $out[$key] = $this->storedBlock($key);
        }

        return $out;
    }

    /** Seconds a stored snapshot counts as fresh (slow-changing blocks may override). */
    public function ttl(string $key): int
    {
        return (int) (config("market.cache_ttl_overrides.{$key}") ?? config('market.cache_ttl', 60));
    }

    public function storedBlock(string $key): BlockResult
    {
        try {
            $latest = MarketSnapshot::latestFor($key);
        } catch (Throwable $e) {
            Log::error("market: cannot read snapshots for {$key}", ['error' => $e->getMessage()]);

            return new BlockResult($key, null, true, 'Database unavailable.');
        }
        $fresh = $latest && $latest->captured_at->gt(now()->subSeconds($this->ttl($key)));
        $error = Cache::get($this->failureKey($key));

        return new BlockResult($key, $latest, ! $fresh && $error !== null, $error, needsRefresh: ! $fresh && $error === null);
    }

    /** Cached read used by the dashboard. */
    public function block(string $key): BlockResult
    {
        try {
            $latest = MarketSnapshot::latestFor($key);
        } catch (Throwable $e) {
            Log::error("market: cannot read snapshots for {$key}", ['error' => $e->getMessage()]);

            return new BlockResult($key, null, true, 'Database unavailable.');
        }

        if ($latest && $latest->captured_at->gt(now()->subSeconds($this->ttl($key)))) {
            return new BlockResult($key, $latest);
        }

        if ($error = Cache::get($this->failureKey($key))) {
            return new BlockResult($key, $latest, true, $error);
        }

        return $this->refresh($key, $latest);
    }

    /** Fetch now (used by scheduled jobs and on cache miss). */
    public function refresh(string $key, ?MarketSnapshot $latest = null): BlockResult
    {
        $errors = [];

        foreach ($this->providers->chainFor($key) as $name) {
            try {
                $provider = $this->providers->get($name);
                if (! $provider->supports($key)) {
                    continue;
                }

                $payload = $provider->fetch($key);

                $snapshot = MarketSnapshot::create([
                    'captured_at' => now(),
                    'source' => $provider->name(),
                    'key' => $key,
                    'payload' => $payload,
                ]);
                Cache::forget($this->failureKey($key));

                return new BlockResult($key, $snapshot);
            } catch (ProviderException $e) {
                $errors[] = "{$name}: {$e->getMessage()}";
                Log::warning("market: {$name} failed for {$key}", ['error' => $e->getMessage()]);
            } catch (Throwable $e) {
                // Unexpected (bad JSON shape, DB hiccup...). Never crash the page.
                $errors[] = "{$name}: unexpected error";
                Log::error("market: {$name} crashed for {$key}", ['exception' => $e]);
            }
        }

        $message = $errors ? implode(' | ', $errors) : 'No configured provider supports this block.';
        Cache::put($this->failureKey($key), $message, (int) config('market.failure_ttl', 120));

        try {
            $latest ??= MarketSnapshot::latestFor($key);
        } catch (Throwable) {
            $latest = null;
        }

        return new BlockResult($key, $latest, true, $message);
    }

    protected function failureKey(string $key): string
    {
        return "market:fail:{$key}";
    }
}
