<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_arithmetic_is_exact_in_cents(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('-0.01', Money::sub('10', '10.01'));
        $this->assertSame('1.01', Money::normalize('1.005'));
        $this->assertSame(0, Money::compare('199', '199.00'));
        $this->assertSame(1, Money::compare('199.01', '199'));
    }

    public function test_percent_rounds_half_up(): void
    {
        $this->assertSame('29.85', Money::percentOf('199.00', '15'));
        $this->assertSame('599.25', Money::percentOf('7990', '7.5'));
        $this->assertSame('0.00', Money::percentOf('0', '15'));
    }
}
