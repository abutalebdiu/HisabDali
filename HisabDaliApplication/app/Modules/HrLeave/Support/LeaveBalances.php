<?php

namespace App\Modules\HrLeave\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\Employees;
use App\Modules\HrLeave\Models\HrLeave;
use App\Modules\HrLeave\Models\HrLeaveAdjust;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.03 What everybody may take in a year and what is left, per kind, in
 * half days:
 *
 *     left = given + carried + adjusted − used
 *
 *  - given: days a year (fewer in the year of joining when the kind says
 *    so), or one day for every N days of work in the attendance of the year;
 *  - carried: what was left at the end of the year before, up to the most;
 *    counted from the year the kind was made here, so what was left from
 *    before the software is written by hand (adjusted);
 *  - used: days of approved leave, by what the attendance says of them.
 *
 * Nothing is stored but the days themselves, so a balance is never wrong
 * after a correction. The only writer of hr_leave_adjusts. Added by hand
 * (batch 19).
 */
final class LeaveBalances
{
    /**
     * given and left are null for a kind without a limit; opens_on is the
     * first day it can be taken when that is still to come.
     *
     * @param  Collection<int, Employee>  $employees
     * @param  Collection<int, HrLeaveKind>  $kinds
     * @return array<string, array<string, array{given: ?int, carried: int, adjusted: int, used: int, waiting: int, left: ?int, opens_on: ?string}>> employee id => kind id => …
     */
    public static function of(Business $business, Collection $employees, Collection $kinds, int $year, ?string $exceptLeave = null): array
    {
        $ids = $employees->map(fn (Employee $e) => (string) $e->getKey())->values()->all();

        if ($ids === [] || $kinds->isEmpty()) {
            return array_fill_keys($ids, []);
        }

        // Only a kind that is kept needs the years before.
        $first = $kinds->filter(fn (HrLeaveKind $k) => $k->carry)->map(fn (HrLeaveKind $k) => self::madeIn($k))->push($year)->min();
        $adjusts = HrLeaveAdjust::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('employee_id', $ids)->whereBetween('year', [$first, $year])
            ->groupBy('employee_id', 'hr_leave_kind_id', 'year')->selectRaw('employee_id, hr_leave_kind_id, year, sum(halves) as halves')->get()
            ->mapWithKeys(fn ($r) => [$r->employee_id.$r->hr_leave_kind_id.$r->year => (int) $r->halves]);
        $waiting = self::waiting($business, $employees, $year, $exceptLeave);
        $out = $left = [];

        for ($y = (int) $first; $y <= $year; $y++) {
            $here = $y === $year ? $kinds : $kinds->filter(fn (HrLeaveKind $k) => $k->carry && self::madeIn($k) <= $y);
            [$used, $came] = self::year($business, $ids, $y, $here->contains(fn (HrLeaveKind $k) => $k->worked_days !== null));

            foreach ($employees as $employee) {
                foreach ($here as $kind) {
                    [$e, $k] = [(string) $employee->getKey(), (string) $kind->getKey()];
                    $given = self::given($employee, $kind, $y, $came[$e] ?? 0);
                    $before = $kind->carry && $y > self::madeIn($kind) ? max(0, (int) ($left[$e][$k] ?? 0)) : 0;
                    $carried = $kind->carry_most !== null ? min($before, 2 * $kind->carry_most) : $before;
                    $adjusted = (int) ($adjusts[$e.$k.$y] ?? 0);
                    $left[$e][$k] = $given === null ? null : $given + $carried + $adjusted - ($used[$e][$k] ?? 0);

                    if ($y === $year) {
                        $out[$e][$k] = ['given' => $given, 'carried' => $carried, 'adjusted' => $adjusted, 'used' => $used[$e][$k] ?? 0, 'waiting' => $waiting[$e][$k] ?? 0, 'left' => $left[$e][$k], 'opens_on' => self::opensOn($employee, $kind)];
                    }
                }
            }
        }

        return $out;
    }

    /** More or fewer days by hand, with a reason: what was left from before, or put right. @throws LeaveException no_limit, nothing_changed */
    public static function adjust(Employee $employee, HrLeaveKind $kind, int $year, int $halves, string $reason, string $userId): HrLeaveAdjust
    {
        if ($halves === 0) {
            throw new LeaveException('nothing_changed', [], 'days');
        }

        if ($kind->days_a_year === null && $kind->worked_days === null) {
            throw new LeaveException('no_limit', ['kind' => $kind->name], 'kind');
        }

        return DB::transaction(function () use ($employee, $kind, $year, $halves, $reason, $userId) {
            $row = new HrLeaveAdjust;
            $row->forceFill(['business_id' => $employee->business_id, 'employee_id' => $employee->getKey(), 'hr_leave_kind_id' => $kind->getKey(), 'year' => $year, 'halves' => $halves, 'reason' => $reason, 'user_id' => $userId, 'created_at' => now()])->save();
            Audit::record('hr.leave.adjusted', $employee, summary: __('hr_leave.audit.adjusted', ['name' => $employee->auditLabel()], 'bn'), meta: ['kind' => $kind->name, 'year' => $year, 'half_days' => $halves, 'reason' => $reason], business: (string) $employee->business_id);

            return $row;
        });
    }

    /** The first day a kind can be taken, when that is after today. */
    public static function opensOn(Employee $employee, HrLeaveKind $kind): ?string
    {
        $day = self::openDay($employee, $kind);

        return $day > Employees::today() ? $day : null;
    }

    public static function openDay(Employee $employee, HrLeaveKind $kind): string
    {
        return $employee->joined_on->copy()->addMonthsNoOverflow((int) $kind->after_months)->toDateString();
    }

    /** Days a year in half days; null = no limit. */
    private static function given(Employee $employee, HrLeaveKind $kind, int $year, int $came): ?int
    {
        if ($kind->worked_days !== null) {
            // Whole days only: 1 for every N days of work (came is in half days).
            return 2 * intdiv($came, 2 * $kind->worked_days);
        }

        if ($kind->days_a_year === null) {
            return null;
        }

        if ($year < $employee->joined_on->year) {
            return 0;
        }

        // The month of joining counts whole; a broken half day goes to the employee.
        return $kind->part_year && $year === $employee->joined_on->year ? intdiv(2 * $kind->days_a_year * (13 - $employee->joined_on->month) + 11, 12) : 2 * $kind->days_a_year;
    }

    /**
     * Half days of leave used per kind, and half days of work, in one year.
     *
     * @param  list<string>  $ids
     * @return array{0: array<string, array<string, int>>, 1: array<string, int>}
     */
    private static function year(Business $business, array $ids, int $year, bool $count): array
    {
        $today = Employees::today();
        $days = LeaveBook::between($business, $ids, $year.'-01-01', $year.'-12-31')->groupBy(fn ($d) => $d->day->format('Y-m'));
        $months = $days->keys()->all();

        if ($count) {
            for ($m = 1; $m <= 12; $m++) {
                $months[] = sprintf('%d-%02d', $year, $m);
            }
        }

        $used = $came = [];

        foreach (array_unique($months) as $month) {
            $marks = $month <= substr($today, 0, 7) ? AttendanceBook::days($business, $ids, $month) : [];

            foreach ($days[$month] ?? [] as $row) {
                [$e, $k, $day] = [(string) $row->employee_id, (string) $row->hr_leave_kind_id, $row->day->toDateString()];
                $used[$e][$k] = ($used[$e][$k] ?? 0) + LeaveBook::covers($row->halves, $day > $today ? null : ($marks[$e][$day]['mark'] ?? null));
            }

            foreach ($count ? $marks : [] as $e => $all) {
                foreach ($all as $d) {
                    $came[$e] = ($came[$e] ?? 0) + (['present' => 2, 'late' => 2, 'half' => 1][$d['mark']] ?? 0);
                }
            }
        }

        return [$used, $came];
    }

    /** Half days asked for and not decided yet. @param Collection<int, Employee> $employees @return array<string, array<string, int>> */
    private static function waiting(Business $business, Collection $employees, int $year, ?string $except): array
    {
        $byId = $employees->keyBy(fn (Employee $e) => (string) $e->getKey());
        $out = [];

        foreach (HrLeave::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('employee_id', $byId->keys()->all())->where('state', HrLeave::ASKED)
            ->where('from_day', '<=', $year.'-12-31')->where('to_day', '>=', $year.'-01-01')->when($except, fn ($q) => $q->whereKeyNot($except))->with('kind')->get() as $leave) {
            $employee = $byId[(string) $leave->employee_id];
            $employee->relationLoaded('business') || $employee->setRelation('business', $business);
            $plan = LeaveBook::plan($employee, $leave->kind, $leave->from_day->toDateString(), $leave->to_day->toDateString(), $leave->half_part !== null);
            $sum = array_sum(array_filter($plan, fn ($day) => str_starts_with($day, $year.'-'), ARRAY_FILTER_USE_KEY));
            $out[(string) $leave->employee_id][(string) $leave->hr_leave_kind_id] = ($out[(string) $leave->employee_id][(string) $leave->hr_leave_kind_id] ?? 0) + $sum;
        }

        return $out;
    }

    private static function madeIn(HrLeaveKind $kind): int
    {
        return Carbon::parse($kind->created_at)->timezone('Asia/Dhaka')->year;
    }
}
