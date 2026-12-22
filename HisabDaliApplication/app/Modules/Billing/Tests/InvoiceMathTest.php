<?php

namespace App\Modules\Billing\Tests;

use App\Modules\Billing\Support\InvoiceMath;
use PHPUnit\Framework\TestCase;

/**
 * The sums of the fee invoice (M32.02, M32.03), without Laravel or a
 * database: periods, part months, add-on units, discount, VAT, shares.
 * Written by hand in batch 10; the same checks were run in plain PHP.
 */
class InvoiceMathTest extends TestCase
{
    public function test_periods_follow_the_calendar_month(): void
    {
        $this->assertSame(['start' => '2027-01-01', 'end' => '2027-01-31', 'months' => 1.0], InvoiceMath::period('2027-01-01', 10));
        $this->assertSame('2027-01-31', InvoiceMath::period('2027-01-17', 10)['end']);
        // Ten days or fewer left: the next month is on the same invoice.
        $this->assertSame(['start' => '2027-01-28', 'end' => '2027-02-28', 'months' => 1.129], InvoiceMath::period('2027-01-28', 10));
        $this->assertSame('2027-01-31', InvoiceMath::period('2026-12-25', 10)['end']);
    }

    public function test_a_part_month_is_charged_by_its_days_in_whole_taka(): void
    {
        $this->assertSame(19900, InvoiceMath::fee(19900, '2027-02-01', '2027-02-28', 100));
        $this->assertSame(9600, InvoiceMath::fee(19900, '2027-01-17', '2027-01-31', 100));
        $this->assertSame(22500, InvoiceMath::fee(19900, '2027-01-28', '2027-02-28', 100));
    }

    public function test_add_on_units_above_the_free_number(): void
    {
        $this->assertSame(3.0, InvoiceMath::units(['2027-01-05' => 2, '2027-01-09' => 5, '2027-01-20' => 3], 2, 'peak', '2027-01-01'));
        $this->assertSame(0.65, InvoiceMath::units(['2027-01-01' => 2, '2027-01-22' => 4], 2, 'prorate', '2027-01-01'));
        $this->assertSame(0.0, InvoiceMath::units([], 2, 'peak', '2027-01-01'));
    }

    public function test_discount_vat_totals_and_shares(): void
    {
        $this->assertSame(1990, InvoiceMath::discount(19900, 10));
        $this->assertSame(2985, InvoiceMath::vat(19900, 15));
        $this->assertSame(
            ['subtotal_paisa' => 59800, 'discount_paisa' => 3990, 'net_paisa' => 55810, 'vat_paisa' => 8372, 'total_paisa' => 64182],
            InvoiceMath::totals([
                ['gross_paisa' => 19900, 'discount_paisa' => 0, 'amount_paisa' => 19900],
                ['gross_paisa' => 39900, 'discount_paisa' => 3990, 'amount_paisa' => 35910],
            ], 15),
        );
        $this->assertSame(1151, array_sum(InvoiceMath::shares(['a' => 333, 'b' => 333, 'c' => 334], 1151)));
    }
}
