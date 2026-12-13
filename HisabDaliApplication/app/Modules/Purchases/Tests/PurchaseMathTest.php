<?php

namespace App\Modules\Purchases\Tests;

use App\Modules\Purchases\Support\PurchaseMath;
use PHPUnit\Framework\TestCase;

/**
 * M11.01 / M11.03 / M11.04 purchase arithmetic without a database: line
 * amounts, discount and charge shares, return value. Money in paisa,
 * quantity in thousandths, rate in ten-thousandths (Num). Hand-written;
 * not run in the build sandbox (checked by hand with plain php).
 */
class PurchaseMathTest extends TestCase
{
    public function test_line_amount_is_quantity_times_rate_rounded_to_paisa(): void
    {
        // 10 bags at ৳3,100.00 = ৳31,000.00.
        $this->assertSame(3100000, PurchaseMath::amount(10000, 31000000));
        // 2.5 kg at ৳33.3333 = ৳83.33.
        $this->assertSame(8333, PurchaseMath::amount(2500, 333333));
    }

    public function test_a_share_always_adds_up_to_the_total(): void
    {
        $shares = PurchaseMath::share(300, [700, 300, 1]);
        $this->assertSame(300, array_sum($shares));
        $this->assertSame([210, 90, 0], array_values($shares));

        // Discount ৳200 over ৳31,000 and ৳12,000.
        $this->assertSame([14419, 5581], array_values(PurchaseMath::discountShares(20000, [3100000, 1200000])));
    }

    public function test_charges_added_to_cost_go_to_stocked_lines_by_their_net_amount(): void
    {
        // FR-M11.04: ৳1,000 and ৳400 of goods, ৳34 van fare added to cost → ৳1,024.29 and ৳409.71.
        $costs = PurchaseMath::costs([
            'a' => ['line_kind' => 'item', 'amount_paisa' => 100000, 'discount_paisa' => 0],
            'b' => ['line_kind' => 'item', 'amount_paisa' => 40000, 'discount_paisa' => 0],
            'c' => ['line_kind' => 'charge', 'amount_paisa' => 3400, 'add_to_cost' => true],
        ], ['a' => true, 'b' => true]);

        $this->assertSame(102429, $costs['a']['cost']);
        $this->assertSame(40971, $costs['b']['cost']);
    }

    public function test_a_charge_not_added_to_cost_leaves_the_stock_cost_alone(): void
    {
        $costs = PurchaseMath::costs([
            'a' => ['line_kind' => 'item', 'amount_paisa' => 100000, 'discount_paisa' => 1000],
            'c' => ['line_kind' => 'charge', 'amount_paisa' => 3400, 'add_to_cost' => false],
        ], ['a' => true]);

        $this->assertSame(99000, $costs['a']['cost']);
    }

    public function test_return_value_is_the_share_of_the_original_net_amount(): void
    {
        // FR-M11.03-02: ৳5,400.00 for 200 kg; 50 kg back → ৳1,350.00.
        $this->assertSame(135000, PurchaseMath::returnValue(540000, 50000, 200000));
    }
}
