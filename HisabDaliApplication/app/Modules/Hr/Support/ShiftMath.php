<?php

namespace App\Modules\Hr\Support;

use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Models\HrShift;
use Illuminate\Support\Carbon;

/**
 * M79.02 Times of a shift on a day, and what times of coming and going mean.
 * Pure: nothing is read or written. Days and typed times are Asia/Dhaka,
 * moments are UTC. Added by hand (batch 18).
 */
final class ShiftMath
{
    private const ZONE = 'Asia/Dhaka';

    /** Ends the next morning. */
    public static function overnight(string $from, string $to): bool
    {
        return $to < $from;
    }

    /** "2026-12-22" and "21:30" as a moment, some days later when asked. */
    public static function at(string $day, string $time, int $daysLater = 0): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $day.' '.$time, self::ZONE)->startOfMinute()->addDays($daysLater)->utc();
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function window(HrShift $shift, string $day): array
    {
        return [self::at($day, $shift->starts_at), self::at($day, $shift->ends_at, self::overnight($shift->starts_at, $shift->ends_at) ? 1 : 0)];
    }

    /**
     * Typed times of one day: 00:30 on a night shift is the next morning, and
     * going before coming is the next day.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public static function typed(string $day, ?string $in, ?string $out, ?HrShift $shift): array
    {
        if (blank($in)) {
            return [null, null];
        }

        $next = $shift !== null && self::overnight($shift->starts_at, $shift->ends_at) && $in < $shift->ends_at;
        $from = self::at($day, $in, $next ? 1 : 0);

        if (blank($out)) {
            return [$from, null];
        }

        $to = self::at($day, $out, $next ? 1 : 0);

        return [$from, $to->lessThanOrEqualTo($from) ? $to->addDay() : $to];
    }

    /** The shift as it is on that day is kept on the row; none on a day off, when nobody can be late. */
    public static function stamp(HrAttendance $row, ?HrShift $shift, bool $dayOff): void
    {
        [$from, $to] = $shift === null || $dayOff ? [null, null] : self::window($shift, $row->day->toDateString());
        $row->forceFill(['shift_name' => $from === null ? null : $shift->name, 'shift_starts_at' => $from, 'shift_ends_at' => $to, 'grace_minutes' => $from === null ? 0 : $shift->grace_minutes]);
    }

    /**
     * Minutes from the times on the row, and the mark unless somebody chose it.
     * Someone who did not come has no times.
     *
     * @param  array<string, mixed>  $settings  HrSettings::of()
     */
    public static function judge(HrAttendance $row, array $settings): void
    {
        if ($row->by_hand && ! $row->came()) {
            $row->forceFill(['in_at' => null, 'out_at' => null, 'self_in' => false, 'self_out' => false]);
        }

        $in = $row->in_at;
        $out = $row->out_at;
        $worked = $in !== null && $out !== null ? self::minutes($in, $out) : 0;
        $after = $in !== null && $row->shift_starts_at !== null ? self::minutes($row->shift_starts_at, $in) : 0;
        $late = $after > $row->grace_minutes ? $after : 0;
        $over = $out !== null && $row->shift_ends_at !== null ? self::minutes($row->shift_ends_at, $out) : 0;
        $over = $over >= max(1, (int) $settings['over_after']) ? min($over, $worked) : 0;
        $row->forceFill(['minutes_worked' => $worked, 'minutes_late' => $late, 'minutes_over' => $over]);

        if ($row->by_hand || $in === null) {
            return;
        }

        $length = $row->shift_starts_at !== null ? self::minutes($row->shift_starts_at, $row->shift_ends_at) : 0;
        $half = ((int) $settings['half_late_minutes'] > 0 && $late > (int) $settings['half_late_minutes'])
            || ($out !== null && $length > 0 && $worked * 100 < $length * (int) $settings['half_work_percent']);
        $row->mark = $half ? 'half' : ($late > 0 ? 'late' : 'present');
    }

    /** Whole minutes from one moment to a later one; 0 when it is not later. */
    public static function minutes(\DateTimeInterface $from, \DateTimeInterface $to): int
    {
        return max(0, intdiv($to->getTimestamp() - $from->getTimestamp(), 60));
    }

    /** "21:30" in Asia/Dhaka. */
    public static function clock(?\DateTimeInterface $at): ?string
    {
        return $at === null ? null : Carbon::instance($at)->timezone(self::ZONE)->format('H:i');
    }
}
