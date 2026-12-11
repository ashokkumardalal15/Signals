<?php

namespace App\MarketData;

use App\MarketData\Contracts\MarketDataProvider;
use InvalidArgumentException;

/** Resolves provider names (config/market.php) to instances. */
class ProviderManager
{
    /** @var array<string, MarketDataProvider> */
    protected array $resolved = [];

    public function get(string $name): MarketDataProvider
    {
        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }
        $class = config("market.providers.{$name}");
        if (! $class) {
            throw new InvalidArgumentException("Unknown market data provider '{$name}'.");
        }

        return $this->resolved[$name] = app($class);
    }

    /** Ordered provider names to try for a block. */
    public function chainFor(string $key): array
    {
        if ($forced = config('market.force_provider')) {
            return [$forced];
        }

        return (array) config("market.sources.{$key}", []);
    }
}
