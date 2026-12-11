<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A personal note only. Nothing here is a recommendation or an order.
 */
class TradeJournal extends Model
{
    protected $table = 'trade_journal';

    protected $fillable = ['entry_date', 'decision_note', 'signals', 'signals_as_of', 'next_day_result'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'signals' => 'array',
            'signals_as_of' => 'datetime',
        ];
    }
}
