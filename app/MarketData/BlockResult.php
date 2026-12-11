<?php

namespace App\MarketData;

use App\Models\MarketSnapshot;
use Carbon\CarbonInterface;

/** What the dashboard shows for one block. */
class BlockResult
{
    protected ?MarketSnapshot $previousSnapshot = null;

    protected bool $previousLoaded = false;

    public function __construct(
        public readonly string $key,
        public readonly ?MarketSnapshot $snapshot,
        public readonly bool $stale = false,
        public readonly ?string $error = null,
        public readonly bool $needsRefresh = false,
    ) {}

    public function label(): string
    {
        return config("market.labels.{$this->key}", $this->key);
    }

    public function data(): ?array
    {
        return $this->snapshot?->payload;
    }

    public function source(): ?string
    {
        return $this->snapshot?->source;
    }

    public function updatedAt(): ?CarbonInterface
    {
        return $this->snapshot?->captured_at?->copy()->setTimezone(config('market.timezone'));
    }

    public function available(): bool
    {
        return $this->snapshot !== null;
    }

    /** Payload of the snapshot taken just before this one (for deltas). */
    public function previous(): ?array
    {
        if (! $this->previousLoaded) {
            $this->previousSnapshot = $this->snapshot?->previous();
            $this->previousLoaded = true;
        }

        return $this->previousSnapshot?->payload;
    }

    public function previousAt(): ?CarbonInterface
    {
        $this->previous();

        return $this->previousSnapshot?->captured_at?->copy()->setTimezone(config('market.timezone'));
    }
}
