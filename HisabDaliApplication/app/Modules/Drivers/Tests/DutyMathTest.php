<?php

namespace App\Modules\Drivers\Tests;

use App\Modules\Drivers\Support\DutyMath;
use PHPUnit\Framework\TestCase;

/** M37.03 When two duties get in each other's way. 2026-12-22 is a Tuesday (2). Added by hand (batch 21). */
class DutyMathTest extends TestCase
{
    private function duty(string $shift, string $from, ?string $to = null, ?array $weekdays = null, ?string $hours = null, array $off = []): array
    {
        [$starts, $ends] = $hours === null ? [null, null] : explode('-', $hours);

        return ['from' => $from, 'to' => $to, 'weekdays' => $weekdays, 'shift' => $shift, 'starts' => $starts, 'ends' => $ends, 'off' => $off];
    }

    private function clash(array $a, array $b): ?string
    {
        $day = DutyMath::clash($a, $b);
        $this->assertSame($day, DutyMath::clash($b, $a), 'the other way round');

        return $day;
    }

    public function test_days_that_count(): void
    {
        $duty = $this->duty('full', '2026-12-01', '2026-12-31', [2, 5], off: [['2026-12-25', '2026-12-25']]);
        $days = array_values(array_filter(array_map(fn ($d) => sprintf('2026-12-%02d', $d), range(1, 31)), fn ($d) => DutyMath::counts($duty, $d)));
        $this->assertSame(['2026-12-01', '2026-12-04', '2026-12-08', '2026-12-11', '2026-12-15', '2026-12-18', '2026-12-22', '2026-12-29'], $days);
        $this->assertFalse(DutyMath::counts($duty, '2027-01-05'));
    }

    public function test_the_same_shift_or_a_whole_day(): void
    {
        $this->assertSame('2026-12-10', $this->clash($this->duty('day', '2026-12-01'), $this->duty('day', '2026-12-10')));
        $this->assertSame('2026-12-10', $this->clash($this->duty('night', '2026-12-01'), $this->duty('full', '2026-12-10', '2026-12-10')));
        $this->assertNull($this->clash($this->duty('day', '2026-12-01'), $this->duty('night', '2026-12-01')));
        $this->assertNull($this->clash($this->duty('full', '2026-12-01', '2026-12-09'), $this->duty('full', '2026-12-10')));
        // Other days of the week; and the first day both drive.
        $this->assertNull($this->clash($this->duty('full', '2026-12-01', null, [0, 1, 2]), $this->duty('full', '2026-12-01', null, [3, 4, 5, 6])));
        $this->assertSame('2026-12-27', $this->clash($this->duty('full', '2026-12-01', null, [0]), $this->duty('full', '2026-12-22', null, [0, 6])));
        $this->assertNull($this->clash($this->duty('full', '2026-12-01', null, [0]), $this->duty('full', '2026-12-22', '2026-12-25', [0, 6])));
    }

    public function test_a_night_runs_into_the_next_morning(): void
    {
        $night = $this->duty('night', '2026-12-01', '2026-12-21', null, '20:00-08:00');
        $this->assertSame('2026-12-22', $this->clash($night, $this->duty('day', '2026-12-22', null, null, '06:00-18:00')));
        $this->assertNull($this->clash($night, $this->duty('day', '2026-12-22', null, null, '08:00-18:00')));
        $this->assertNull($this->clash($night, $this->duty('day', '2026-12-23', null, null, '06:00-18:00')));
        // The day before the night starts; hours on the same day.
        $this->assertSame('2026-12-01', $this->clash($night, $this->duty('day', '2026-12-01', '2026-12-01', null, '08:00-20:30')));
        $this->assertNull($this->clash($night, $this->duty('day', '2026-12-01', '2026-12-01', null, '08:00-20:00')));
        // Without hours nobody knows.
        $this->assertNull($this->clash($night, $this->duty('full', '2026-12-22')));
        // Friday's night into Saturday's morning, every week.
        $this->assertSame('2026-12-05', $this->clash($this->duty('night', '2026-12-01', null, [5], '22:00-07:00'), $this->duty('day', '2026-12-01', null, [6], '06:00-18:00')));
    }

    public function test_days_off_for_a_substitute(): void
    {
        $regular = $this->duty('full', '2026-12-01', off: [['2026-12-22', '2026-12-23']]);
        $this->assertNull($this->clash($regular, $this->duty('full', '2026-12-22', '2026-12-23')));
        $this->assertSame('2026-12-24', $this->clash($regular, $this->duty('full', '2026-12-22', '2026-12-24')));
        // Off for longer than a week: still found after it.
        $this->assertSame('2027-01-20', $this->clash($this->duty('full', '2026-12-01', off: [['2026-12-22', '2027-01-19']]), $this->duty('full', '2026-12-22')));
        $this->assertNull($this->clash($this->duty('full', '2026-12-01', '2027-01-19', off: [['2026-12-22', '2027-01-19']]), $this->duty('full', '2026-12-22')));
    }
}
