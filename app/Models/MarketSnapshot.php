<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MarketSnapshot extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['captured_at', 'source', 'key', 'payload'];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    public function scopeForKey(Builder $query, string $key): Builder
    {
        return $query->where('key', $key);
    }

    public static function latestFor(string $key): ?self
    {
        return static::forKey($key)->orderByDesc('captured_at')->orderByDesc('id')->first();
    }

    /** The snapshot of the same key taken just before this one. */
    public function previous(): ?self
    {
        return static::forKey($this->key)
            ->where(fn ($q) => $q->where('captured_at', '<', $this->captured_at)
                ->orWhere(fn ($q) => $q->where('captured_at', $this->captured_at)->where('id', '<', $this->id)))
            ->orderByDesc('captured_at')->orderByDesc('id')
            ->first();
    }
}
