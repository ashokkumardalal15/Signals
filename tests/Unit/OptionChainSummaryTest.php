<?php

namespace Tests\Unit;

use App\MarketData\OptionChainSummary;
use PHPUnit\Framework\TestCase;

class OptionChainSummaryTest extends TestCase
{
    public function test_totals_pcr_max_oi_and_max_pain(): void
    {
        $rows = [
            ['strike' => 100.0, 'ce_oi' => 10, 'pe_oi' => 50],
            ['strike' => 110.0, 'ce_oi' => 30, 'pe_oi' => 30],
            ['strike' => 120.0, 'ce_oi' => 60, 'pe_oi' => 5],
        ];
        $s = OptionChainSummary::build('NIFTY', '15-Dec-2026', 111.0, $rows, 1);

        $this->assertSame(100, $s['total_call_oi']);
        $this->assertSame(85, $s['total_put_oi']);
        $this->assertSame(0.85, $s['pcr']);
        $this->assertSame(120.0, $s['max_call_oi_strike']);
        $this->assertSame(100.0, $s['max_put_oi_strike']);
        $this->assertSame(110.0, $s['atm_strike']);
        $this->assertSame(110.0, $s['max_pain']);
        $this->assertCount(3, $s['strikes']);
    }
}
