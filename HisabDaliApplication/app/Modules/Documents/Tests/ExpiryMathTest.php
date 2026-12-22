<?php

namespace App\Modules\Documents\Tests;

use App\Modules\Documents\Support\ExpiryMath;
use PHPUnit\Framework\TestCase;

/** M34.02 The sums behind an expiry reminder. Plain PHP, no database. Added by hand (batch 11). */
class ExpiryMathTest extends TestCase
{
    public function test_days_are_read_in_bangla_and_english(): void
    {
        $this->assertSame([30, 7, 1], ExpiryMath::parseDays('৭, ৩০ ,১'));
        $this->assertSame([30, 7], ExpiryMath::parseDays('30 7 7'));
        $this->assertSame([], ExpiryMath::parseDays(''));
        $this->assertNull(ExpiryMath::parseDays('30, soon'));
        $this->assertNull(ExpiryMath::parseDays('0'));
        $this->assertNull(ExpiryMath::parseDays('400', 365));
    }

    public function test_the_step_is_the_smallest_one_reached(): void
    {
        $days = [30, 7, 1];
        $this->assertNull(ExpiryMath::step(31, $days));
        $this->assertSame(30, ExpiryMath::step(30, $days));
        $this->assertSame(30, ExpiryMath::step(8, $days));
        $this->assertSame(7, ExpiryMath::step(5, $days));
        $this->assertSame(1, ExpiryMath::step(0, $days));
        $this->assertSame(0, ExpiryMath::step(-1, $days));
    }

    public function test_days_left_and_usual_end(): void
    {
        $this->assertSame(7, ExpiryMath::daysLeft('2026-12-25', '2027-01-01'));
        $this->assertSame(-1, ExpiryMath::daysLeft('2027-01-02', '2027-01-01'));
        $this->assertSame('2027-06-30', ExpiryMath::endDate('2026-07-01', 12));
        $this->assertSame('2027-02-27', ExpiryMath::endDate('2026-08-31', 6));
    }
}
