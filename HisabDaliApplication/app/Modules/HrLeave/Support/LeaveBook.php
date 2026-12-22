<?php

namespace App\Modules\HrLeave\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\HrLeave\Models\HrLeaveDay;
use App\Modules\HrLeave\Models\HrLeaveKind;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * M79.03 Reading leave: for payroll (M79.05), the balances and the calendar.
 *
 *     LeaveBook::month($business, $employeeIds, '2026-12')
 *
 * Everything is counted in half days (int). The attendance has the last
 * word: somebody on leave who came after all used no leave that day, and one
 * who came for half of it used half (covers()).
 *
 * For pay: leave lies only on days marked "leave" (2 half days) and "half"
 * (1); paid_halves of them are paid all the same. A day marked absent is
 * absent, with or without a leave, and uses none.
 *
 * Added by hand (batch 19).
 */
final class LeaveBook
{
    /**
     * Leave of the month in half days, up to today. paid_halves and
     * unpaid_halves are everything: days marked "leave" for which no leave
     * was written here (unnamed_halves) are already in one of the two, by
     * the setting of the business. Days whose wage the farm (M07) wrote are
     * left out.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array{paid_halves: int, unpaid_halves: int, unnamed_halves: int}>
     */
    public static function month(Business $business, array $employeeIds, string $month): array
    {
        $out = array_fill_keys($employeeIds, ['paid_halves' => 0, 'unpaid_halves' => 0, 'unnamed_halves' => 0]);

        if ($employeeIds === []) {
            return $out;
        }

        $named = self::between($business, $employeeIds, ...AttendanceBook::span($month))->groupBy('employee_id')->map(fn (Collection $rows) => $rows->keyBy(fn (HrLeaveDay $d) => $d->day->toDateString()));
        $rest = (int) LeaveSettings::of($business)['unnamed_paid'] === 1 ? 'paid_halves' : 'unpaid_halves';

        foreach (AttendanceBook::days($business, $employeeIds, $month) as $id => $days) {
            foreach ($days as $day => $d) {
                if ($d['from'] === 'labour') {
                    continue;
                }

                $row = $named[$id][$day] ?? null;
                // A day nobody marked is payroll's own warning, not leave.
                $covered = $row === null || $d['mark'] === null ? 0 : self::covers($row->halves, $d['mark']);
                $row === null || $out[$id][$row->paid ? 'paid_halves' : 'unpaid_halves'] += $covered;

                if ($d['mark'] === 'leave' && $covered < 2) {
                    $out[$id][$rest] += 2 - $covered;
                    $out[$id]['unnamed_halves'] += 2 - $covered;
                }
            }
        }

        return $out;
    }

    /** How many half days of a day's leave (1 or 2) were really used, by what the attendance says of that day. */
    public static function covers(int $halves, ?string $mark): int
    {
        return match (true) {
            $mark === null || $mark === 'leave' => $halves,
            $mark === 'half' => 1,
            default => 0,
        };
    }

    /**
     * The days a leave takes, day => half days: only days on which the
     * employee works here, and days off only when the kind counts them.
     *
     * @return array<string, int>
     */
    public static function plan(Employee $employee, HrLeaveKind $kind, string $from, string $to, bool $half = false): array
    {
        $off = $kind->count_off ? [] : AttendanceBook::daysOff($employee->business, $from, $to);
        $out = [];

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $day = $date->toDateString();

            if (! array_key_exists($day, $off) && $employee->wasThereOn($day)) {
                $out[$day] = $half ? 1 : 2;
            }
        }

        return $out;
    }

    /** Days of approved leave in a span. @param list<string>|null $employeeIds @return Collection<int, HrLeaveDay> */
    public static function between(Business $business, ?array $employeeIds, string $from, string $to): Collection
    {
        return HrLeaveDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('live', true)->whereBetween('day', [$from, $to])
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('employee_id', $employeeIds))->with('kind')->orderBy('day')->get();
    }

    /** "2½" of 5 half days, in the digits of the page. */
    public static function show(?int $halves): string
    {
        if ($halves === null) {
            return '∞';
        }

        $n = abs($halves);
        $whole = intdiv($n, 2);

        return ($halves < 0 ? '−' : '').($whole === 0 && $n === 1 ? '' : \App\Support\Display::number($whole)).($n % 2 === 1 ? '½' : '');
    }

    /** "2.5" of 5 half days, for a file. */
    public static function plain(?int $halves): string
    {
        return $halves === null ? '' : ($halves < 0 ? '-' : '').intdiv(abs($halves), 2).(abs($halves) % 2 === 1 ? '.5' : '');
    }
}
