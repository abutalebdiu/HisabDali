<?php

namespace App\Modules\Stock\Tests;

use App\Modules\Stock\Support\CostMath;
use App\Modules\Stock\Support\Num;
use PHPUnit\Framework\TestCase;

/**
 * M13.07 moving average and crop cost arithmetic, without a database.
 * Units: quantity thousandths, money paisa, rate ten-thousandths (Num).
 * Hand-written; not run in the build sandbox.
 */
class CostMathTest extends TestCase
{
    public function test_numbers_parse_bangla_digits_and_round_half_away_from_zero(): void
    {
        $this->assertSame(800000, Num::parse('৮০০', Num::QTY));
        $this->assertSame(1200500, Num::parse('1,২০০.৫', Num::QTY));
        $this->assertSame(300000, Num::parse('30', Num::RATE));
    }

    public function test_an_out_takes_the_average_and_the_last_out_takes_all_value_left(): void
    {
        // BR-M13.07-01: 10 kg worth ৳500, 4 kg out → ৳200.
        $this->assertSame(20000, CostMath::outCost(10000, 50000, null, 4000));

        // BR-M13.07-02: 3 kg worth ৳100 (33.33/kg), 3 kg out → all ৳100, no paisa left.
        $this->assertSame(10000, CostMath::outCost(3000, 10000, null, 3000));

        // Nothing on hand: the last average.
        $this->assertSame(2400, CostMath::outCost(0, 0, 120000, 2000));
    }

    public function test_shortage_is_revalued_when_stock_comes_in(): void
    {
        // BR-M13.07-09: 2 kg short at ৳10/kg (value -৳20); 5 kg come in for ৳60 (৳12/kg).
        // The 2 kg should cost ৳24, they carried ৳20 → stock too high by ৳4.
        $this->assertSame(400, CostMath::shortageDifference(-2000, -2000, 5000, 6000));

        // No shortage, nothing to revalue.
        $this->assertSame(0, CostMath::shortageDifference(4000, 4000, 1000, 1200));

        // Zero stock still holding value (a reversal at original cost): it all goes.
        $this->assertSame(150, CostMath::shortageDifference(0, 150, 1000, 1200));
    }

    public function test_harvest_estimate_spreads_the_cost_over_the_planned_yield(): void
    {
        // BR-M13.07-07: cost ৳1,000, nothing moved, 600 of 1,000 kg planned → ৳600.
        $this->assertSame(60000, CostMath::harvestEstimate(100000, 0, 600000, 1000000, 0));

        // No plan: all cost not yet moved.
        $this->assertSame(100000, CostMath::harvestEstimate(100000, 0, 600000, null, 0));

        // Harvest beyond the plan: max(P − H, h) keeps the share at 1.
        $this->assertSame(40000, CostMath::harvestEstimate(100000, 60000, 300000, 1000000, 800000));

        // Cost already moved or no cost → 0.
        $this->assertSame(0, CostMath::harvestEstimate(100000, 100000, 300000, 1000000, 0));
        $this->assertSame(0, CostMath::harvestEstimate(0, 0, 300000, 1000000, 0));
    }

    public function test_true_up_at_completion_moves_only_the_share_still_in_stock(): void
    {
        // BR-M13.07-08: R = ৳200 left; half the harvest still in stock → ৳100 to stock.
        $this->assertSame([10000, 20000], CostMath::trueUp(100000, 80000, 500000, 1000000));

        // More in stock than harvested (stock not tracked by lot) is capped at the harvest.
        $this->assertSame([20000, 20000], CostMath::trueUp(100000, 80000, 2000000, 1000000));

        // Over-estimated: R is negative and comes back the same way.
        $this->assertSame([-5000, -10000], CostMath::trueUp(100000, 110000, 500000, 1000000));

        // Nothing harvested.
        $this->assertSame([0, 20000], CostMath::trueUp(100000, 80000, 0, 0));
    }
}
