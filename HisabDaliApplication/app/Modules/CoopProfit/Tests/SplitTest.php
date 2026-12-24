<?php

namespace App\Modules\CoopProfit\Tests;

use App\Modules\CoopProfit\Support\Split;
use PHPUnit\Framework\TestCase;

/** M49.05 A sum in whole paisa by weights. Added by hand (batch 31). */
class SplitTest extends TestCase
{
    public function test_it_always_adds_up_and_the_largest_remainders_get_the_rest(): void
    {
        $this->assertSame(['a' => 34, 'b' => 33, 'c' => 33], Split::by(100, ['a' => 1, 'b' => 1, 'c' => 1]));
        // 100/6 = 16.67, 33.33, 50: the missing paisa goes to the first.
        $this->assertSame(['a' => 17, 'b' => 33, 'c' => 50], Split::by(100, ['a' => 1, 'b' => 2, 'c' => 3]));
        $this->assertSame(['a' => 0, 'b' => 7], Split::by(7, ['a' => 0, 'b' => 9]));
        $this->assertSame([], Split::by(100, []));
        $this->assertSame([], Split::by(100, ['a' => 0]));
    }

    public function test_products_larger_than_an_integer_stay_exact(): void
    {
        $sum = 1_000_000_000_001;
        $weights = ['a' => 3_000_000_000_000, 'b' => 3_000_000_000_000, 'c' => 1_000_000_000_000];
        $got = Split::by($sum, $weights);
        $this->assertSame($sum, array_sum($got));
        // 3/7 and 1/7 of it: 428571428571.857… and 142857142857.285…
        $this->assertSame(['a' => 428_571_428_572, 'b' => 428_571_428_572, 'c' => 142_857_142_857], $got);
    }
}
