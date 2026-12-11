<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One short-view list entry for a day, and what actually happened the next trading day. */
class WatchPick extends Model
{
    protected $fillable = ['pick_date', 'kind', 'symbol', 'ref_price', 'meta', 'next_date', 'next_open', 'next_high', 'next_low', 'next_price', 'price_time',
        'next_change_pct', 'next_close', 'nifty_change_pct', 'outcome', 'why'];

    /** Return of the reading: % move in the expected direction (up list: rise, down list: fall). Null for index picks. */
    public function edge(?float $price = null): ?float
    {
        $price ??= $this->next_price;
        if ($this->kind === 'index_range' || $price === null || ! $this->ref_price) {
            return null;
        }

        return round(($this->kind === 'stock_up' ? 1 : -1) * ($price - $this->ref_price) / $this->ref_price * 100, 3);
    }

    protected function casts(): array
    {
        return ['pick_date' => 'date', 'next_date' => 'date', 'meta' => 'array', 'ref_price' => 'float', 'next_price' => 'float', 'next_change_pct' => 'float',
            'next_open' => 'float', 'next_high' => 'float', 'next_low' => 'float', 'next_close' => 'float', 'nifty_change_pct' => 'float', 'why' => 'array'];
    }
}
