<?php

namespace App\Modules\Pos\Tests;

use App\Modules\Pos\Support\Code128;
use App\Modules\Pos\Support\PosSale;
use Tests\TestCase;

/**
 * M14.02 Code 128 barcodes (pure PHP, no package) and M14.01 change on a
 * POS bill. No database. Hand-written (batch 9); not run in the build
 * sandbox (no vendor/).
 */
class Code128Test extends TestCase
{
    public function test_digits_use_set_c_and_the_last_odd_digit_set_b(): void
    {
        // Start C, 12, 34, Code B, "5", check (105 + 12 + 2·34 + 3·100 + 4·21 = 569 → 569 mod 103 = 54), Stop.
        $this->assertSame([105, 12, 34, 100, 21, 54, 106], Code128::symbols('12345'));
    }

    public function test_letters_use_set_b_with_the_right_check(): void
    {
        $symbols = Code128::symbols('PJJ123C');
        $this->assertSame(104, $symbols[0]);
        $this->assertSame(55, $symbols[count($symbols) - 2]);
        $this->assertSame(106, $symbols[count($symbols) - 1]);
    }

    public function test_bars_add_up_and_the_svg_names_the_code(): void
    {
        $this->assertSame(array_sum(Code128::widths('DAL-001')) + 2 * Code128::QUIET, Code128::modules('DAL-001'));
        // 11 modules a symbol, 13 for Stop, 10 quiet modules each side.
        $this->assertSame(11 * 9 + 13 + 20, Code128::modules('DAL-001'));

        $svg = Code128::svg('DAL-001');
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('aria-label="DAL-001"', $svg);
    }

    public function test_only_printable_ascii_codes_are_supported(): void
    {
        $this->assertTrue(Code128::supports('ABC-12/3.x'));
        $this->assertFalse(Code128::supports(''));
        $this->assertFalse(Code128::supports('ডাল'));
    }

    public function test_change_comes_off_the_drawer_account_first(): void
    {
        // Bill ৳220; ৳200 by bKash and ৳50 in cash → ৳30 change, out of the cash.
        [$lines, $tendered, $change] = PosSale::payments([
            ['account_id' => 'bkash', 'amount' => '200'],
            ['account_id' => 'cash', 'amount' => '50'],
        ], 22000, 'cash');

        $this->assertSame(25000, $tendered);
        $this->assertSame(3000, $change);
        $this->assertSame([['account_id' => 'bkash', 'amount' => '200.00'], ['account_id' => 'cash', 'amount' => '20.00']], $lines);
    }

    public function test_no_change_when_the_money_is_short(): void
    {
        [$lines, $tendered, $change] = PosSale::payments([['account_id' => 'cash', 'amount' => '100']], 22000, 'cash');

        $this->assertSame(10000, $tendered);
        $this->assertSame(0, $change);
        $this->assertSame([['account_id' => 'cash', 'amount' => '100.00']], $lines);
    }
}
