<?php

namespace App\Modules\Hr\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Models\HrHoliday;
use App\Modules\Hr\Models\HrMonth;
use App\Modules\Hr\Models\HrShift;
use App\Modules\Labour\Models\Attendance as LabourRow;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * M79.02 Reading attendance, for the month sheet and for payroll (M79.05):
 *
 *     AttendanceBook::month($business, $employeeIds, '2026-12')
 *
 * One day has one answer, from the first of these that has one:
 *  1. the farm's wage sheet (M07.02, labour_attendances): what is written
 *     there is what happened, and its wage is already in the books;
 *  2. HR's own row (hr_attendances);
 *  3. a holiday or weekly day off;
 *  4. nothing yet ("not marked").
 * So a farm worker who is also an employee is never written twice, whether
 * M07 or M79 is switched on later, off or both; nothing is copied. The days
 * whose wage M07 has already posted are counted in labour_days, and payroll
 * must not pay those again.
 *
 * A closed month answers with what was kept when it was closed.
 * Added by hand (batch 18).
 */
final class AttendanceBook
{
    /** What month() counts; every day an employee was there is in exactly one of the first seven. */
    public const DAYS = ['present', 'late', 'half', 'absent', 'leave', 'holiday', 'not_marked'];

    public const MINUTES = ['minutes_worked', 'minutes_over', 'minutes_late'];

    /**
     * Figures per employee. present is "came in time": late and half are days
     * of their own. worked_off are days off on which they came (also in
     * present or half); labour_full and labour_half are days paid by M07.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array{present: int, late: int, half: int, absent: int, leave: int, holiday: int, not_marked: int, worked_off: int, labour_full: int, labour_half: int, minutes_worked: int, minutes_over: int, minutes_late: int}>
     */
    public static function month(Business $business, array $employeeIds, string $month): array
    {
        return array_map(self::count(...), self::days($business, $employeeIds, $month));
    }

    /**
     * Every day of the month on which each employee was there, up to today.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array<string, array{mark: ?string, from: ?string, off: bool, in: ?string, out: ?string, worked: int, over: int, late: int}>> employee id => day => …; from is labour, hr, calendar or null
     */
    public static function days(Business $business, array $employeeIds, string $month): array
    {
        $closed = HrMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month', $month)->whereNotNull('closed_at')->first();
        $kept = array_intersect_key((array) ($closed?->totals ?? []), array_flip($employeeIds));
        $out = array_map(fn ($days) => array_map(self::unpack(...), (array) $days), $kept);
        $rest = array_values(array_diff($employeeIds, array_keys($kept)));

        return $out + ($rest === [] ? [] : self::live($business, $rest, $month));
    }

    /** What days() would say without a closed month. @param list<string> $employeeIds @return array<string, array<string, array<string, mixed>>> */
    public static function live(Business $business, array $employeeIds, string $month): array
    {
        [$from, $to] = self::span($month);
        $to = min($to, Employees::today());
        $employees = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($employeeIds)->get();
        $rows = HrAttendance::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('employee_id', $employeeIds)
            ->whereBetween('day', [$from, $to])->get()->groupBy(fn (HrAttendance $r) => (string) $r->employee_id);
        $labour = self::labour($business, $employees, $from, $to);
        $off = self::daysOff($business, $from, $to);
        $out = [];

        foreach ($employees as $employee) {
            $id = (string) $employee->getKey();
            $mine = ($rows[$id] ?? collect())->keyBy(fn (HrAttendance $r) => $r->day->toDateString());
            $out[$id] = [];

            foreach ($from > $to ? [] : CarbonPeriod::create($from, $to) as $date) {
                $day = $date->toDateString();
                $row = $mine[$day] ?? null;

                if (! $employee->wasThereOn($day) && $row === null) {
                    continue;
                }

                $isOff = array_key_exists($day, $off);
                $farm = $labour[$id][$day] ?? null;
                $out[$id][$day] = match (true) {
                    $farm !== null => ['mark' => $farm, 'from' => 'labour', 'off' => $isOff, 'in' => null, 'out' => null, 'worked' => 0, 'over' => 0, 'late' => 0],
                    $row !== null => ['mark' => $row->mark === 'off' ? 'holiday' : $row->mark, 'from' => 'hr', 'off' => $isOff || $row->mark === 'off', 'in' => ShiftMath::clock($row->in_at), 'out' => ShiftMath::clock($row->out_at),
                        'worked' => $row->minutes_worked, 'over' => $row->minutes_over, 'late' => $row->minutes_late],
                    default => ['mark' => $isOff ? 'holiday' : null, 'from' => $isOff ? 'calendar' : null, 'off' => $isOff, 'in' => null, 'out' => null, 'worked' => 0, 'over' => 0, 'late' => 0],
                };
            }
        }

        return $out;
    }

    /** @param array<string, array<string, mixed>> $days @return array<string, int> */
    public static function count(array $days): array
    {
        $sum = array_fill_keys([...self::DAYS, 'worked_off', 'labour_full', 'labour_half', ...self::MINUTES], 0);

        foreach ($days as $day) {
            $sum[$day['mark'] ?? 'not_marked']++;
            $came = in_array($day['mark'], HrAttendance::CAME, true);
            $sum['worked_off'] += $day['off'] && $came ? 1 : 0;
            $sum['labour_full'] += $day['from'] === 'labour' && $day['mark'] === 'present' ? 1 : 0;
            $sum['labour_half'] += $day['from'] === 'labour' && $day['mark'] === 'half' ? 1 : 0;
            $sum['minutes_worked'] += $day['worked'];
            $sum['minutes_over'] += $day['over'];
            $sum['minutes_late'] += $day['late'];
        }

        return $sum;
    }

    public static function isClosed(Business $business, string $month): bool
    {
        return HrMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month', $month)->whereNotNull('closed_at')->exists();
    }

    /** The day's farm rows by employee: employee id => present or half. @param Collection<int, Employee> $employees @return array<string, string> */
    public static function labourOn(Business $business, Collection $employees, string $day): array
    {
        return array_map(fn (array $days) => $days[$day], self::labour($business, $employees, $day, $day));
    }

    /** Days off in a span: day => name of the holiday, or null for the weekly one. @return array<string, ?string> */
    public static function daysOff(Business $business, string $from, string $to): array
    {
        $weekly = (array) HrSettings::of($business)['weekly_off'];
        $out = [];

        if ($weekly !== [] && $from <= $to) {
            foreach (CarbonPeriod::create($from, $to) as $date) {
                if (in_array(strtolower($date->format('D')), $weekly, true)) {
                    $out[$date->toDateString()] = null;
                }
            }
        }

        foreach (HrHoliday::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereBetween('day', [$from, $to])->get() as $holiday) {
            $out[$holiday->day->toDateString()] = $holiday->name;
        }

        return $out;
    }

    /** The employee's own shift, else the main one of the business, else none. */
    public static function shiftOf(Employee $employee): ?HrShift
    {
        return $employee->shift ?? HrShift::query()->withoutGlobalScope('business')->where('business_id', $employee->business_id)->where('is_default', true)->first();
    }

    /** First and last day of "2026-12". @return array{0: string, 1: string} */
    public static function span(string $month): array
    {
        $first = Carbon::createFromFormat('Y-m-d', $month.'-01', 'Asia/Dhaka');

        return [$first->toDateString(), $first->copy()->endOfMonth()->toDateString()];
    }

    /**
     * What to say on the farm's wage sheet about people who are employees too
     * (M07.02 warns, never refuses): the month is closed, or HR has them away
     * that day. Empty while M79 is off.
     *
     * @param  list<string>  $partyIds
     * @return list<string>
     */
    public static function labourWarnings(Business $business, string $day, array $partyIds): array
    {
        if (! in_array('M79', \App\Support\Fields\CustomFields::modulesOn($business), true)) {
            return [];
        }

        $out = [];
        $closed = self::isClosed($business, substr($day, 0, 7));
        $employees = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $partyIds)->with('party')->get();
        $away = HrAttendance::query()->withoutGlobalScope('business')->whereIn('employee_id', $employees->modelKeys())->where('day', $day)->whereIn('mark', ['absent', 'leave'])->pluck('mark', 'employee_id');

        foreach ($employees as $employee) {
            if ($closed) {
                $out[] = __('hr_attendance.labour.closed', ['name' => $employee->displayName()]);
            } elseif (isset($away[$employee->getKey()])) {
                $out[] = __('hr_attendance.labour.away', ['name' => $employee->displayName(), 'mark' => __('hr_attendance.marks.'.$away[$employee->getKey()])]);
            }
        }

        return $out;
    }

    /** A day as it is kept in a closed month: a short list. @param array<string, mixed> $day @return list<mixed> */
    public static function pack(array $day): array
    {
        return [$day['mark'], $day['from'], $day['off'] ? 1 : 0, $day['in'], $day['out'], $day['worked'], $day['over'], $day['late']];
    }

    /** @param list<mixed> $day @return array<string, mixed> */
    private static function unpack(array $day): array
    {
        return ['mark' => $day[0], 'from' => $day[1], 'off' => (bool) $day[2], 'in' => $day[3], 'out' => $day[4], 'worked' => (int) $day[5], 'over' => (int) $day[6], 'late' => (int) $day[7]];
    }

    /**
     * Farm rows (M07.02) of these people: half a day when the portions of the
     * day come to less than one, a whole one for a contract or a group.
     *
     * @param  Collection<int, Employee>  $employees
     * @return array<string, array<string, string>> employee id => day => present or half
     */
    private static function labour(Business $business, Collection $employees, string $from, string $to): array
    {
        $byParty = $employees->mapWithKeys(fn (Employee $e) => [(string) $e->party_id => (string) $e->getKey()])->all();

        if ($byParty === []) {
            return [];
        }

        $sums = [];

        foreach (LabourRow::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', array_keys($byParty))
            ->where('status', LabourRow::DONE)->whereBetween('worked_on', [$from, $to])->get(['party_id', 'worked_on', 'pay_basis', 'headcount', 'qty']) as $row) {
            $id = $byParty[(string) $row->party_id];
            $day = $row->worked_on->toDateString();
            $sums[$id][$day] = ($sums[$id][$day] ?? 0) + ($row->pay_basis === 'day' && (int) $row->headcount === 1 ? (int) round((float) $row->qty * 1000) : 1000);
        }

        return array_map(fn (array $days) => array_map(fn (int $portion) => $portion >= 1000 ? 'present' : 'half', $days), $sums);
    }
}
