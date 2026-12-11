<?php

namespace Tests\Unit;

use App\Support\Fmt;
use PHPUnit\Framework\TestCase;

class FmtTest extends TestCase
{
    public function test_indian_grouping_and_signs(): void
    {
        $this->assertSame('12,34,567.80', Fmt::num(1234567.8));
        $this->assertSame('-25,681', Fmt::num(-25681, 0));
        $this->assertSame('—', Fmt::num(null));
        $this->assertSame('+0.31%', Fmt::signed(0.31, 2, '%'));
        $this->assertSame('40.35 L', Fmt::lakh(4034720));
        $this->assertStringContainsString('down', (string) Fmt::chg(-38, -0.15));
        $this->assertStringContainsString('▼', (string) Fmt::chg(-38, -0.15));
    }
}
