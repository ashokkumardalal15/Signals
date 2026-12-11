<?php

namespace App\MarketData\Contracts;

use App\MarketData\Exceptions\ProviderException;

/**
 * A read-only source of market data. Implementations must never place,
 * modify or cancel orders.
 *
 * Block keys: indices, futures_premium, option_chain_nifty,
 * option_chain_banknifty, india_vix, fii_dii, gift_nifty, us_markets,
 * asia_markets, commodities_fx.
 */
interface MarketDataProvider
{
    /** Short name stored as the snapshot "source". */
    public function name(): string;

    /** Whether this provider can (currently) serve the block. */
    public function supports(string $key): bool;

    /**
     * Fetch one block as a normalised array.
     *
     * @throws ProviderException
     */
    public function fetch(string $key): array;
}
