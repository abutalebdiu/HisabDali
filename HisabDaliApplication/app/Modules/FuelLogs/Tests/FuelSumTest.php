<?php

namespace App\Modules\FuelLogs\Tests;

use App\Modules\FuelLogs\Support\FuelException;
use App\Modules\FuelLogs\Support\FuelSum;
use Tests\TestCase;

/** M40.02 Any two of quantity, rate and sum give the third, to the paisa. Added by hand (batch 25). */
class FuelSumTest extends TestCase
{
    /** @return array{0: int, 1: int, 2: int, 3: bool} */
    private function sum(mixed ...$given): array
    {
        return array_values(FuelSum::of(...$given));
    }

    private function refused(mixed ...$given): string
    {
        try {
            FuelSum::of(...$given);
        } catch (FuelException $e) {
            return $e->reason;
        }

        return 'none';
    }

    public function test_two_give_the_third(): void
    {
        $this->assertSame([20000, 10450, 209000, false], $this->sum(20000, 10450, null));
        // 4.785 litres for ৳500 at ৳104.50.
        $this->assertSame([4785, 10450, 50000, false], $this->sum(null, 10450, 50000));
        $this->assertSame([19140, 10449, 200000, false], $this->sum(19140, null, 200000));
        // Half a paisa goes up.
        $this->assertSame([1005, 10100, 10151, false], $this->sum(1005, 10100, null));
    }

    public function test_three_have_to_agree_and_the_sum_stays_as_paid(): void
    {
        $this->assertSame([4780, 10450, 50000, false], $this->sum(4780, 10450, 50000));
        $this->assertSame('no_agree', $this->refused(4000, 10450, 50000));
    }

    public function test_one_alone_takes_the_last_rate_or_is_refused(): void
    {
        $this->assertSame([10000, 10500, 105000, true], $this->sum(10000, null, null, 10500));
        $this->assertSame([10000, 10500, 105000, true], $this->sum(null, null, 105000, 10500));
        $this->assertSame('two_of_three', $this->refused(10000, null, null));
        $this->assertSame('two_of_three', $this->refused(null, 10500, null, 10500));
        $this->assertSame('two_of_three', $this->refused(null, null, null, 10500));
        // What the driver paid himself need not be known.
        $this->assertSame([10000, 0, 0, false], $this->sum(10000, null, null, null, true));
        $this->assertSame('too_small', $this->refused(null, 9999999, 1));
    }
}
