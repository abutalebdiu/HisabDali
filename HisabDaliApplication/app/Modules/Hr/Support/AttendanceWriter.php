<?php

namespace App\Modules\Hr\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Models\HrAttendanceChange;
use App\Modules\Hr\Models\HrMonth;
use App\Modules\Hr\Models\HrShift;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M79.02 The only writer of hr_attendances and of their history.
 *
 *  - sheet(): one day for many employees; what did not change is not written;
 *  - day(): one employee's day with times and a note;
 *  - selfIn(), selfOut(): the employee's own press.
 *  - leave(), unleave(): an approved leave and one taken back (M79.03, batch 19).
 *
 * Every write holds the row of the month (hr_months), so a month cannot be
 * closed in between and two presses cannot both count. Never written: a day
 * to come, a closed month, a day before somebody joined or after they left,
 * a day whose farm wage is written in M07. A past day needs a reason and can
 * be changed for the days the business has set. Added by hand (batch 18).
 */
final class AttendanceWriter
{
    /**
     * @param  array<string, string>  $marks  employee id => mark; one left out stays as it is
     * @return int how many were written
     *
     * @throws HrException month_closed, day_to_come, day_too_old, reason_needed
     */
    public static function sheet(Business $business, string $day, array $marks, ?string $reason, string $userId): int
    {
        self::mayChange($business, $day, $reason);

        return self::inMonth($business, $day, function () use ($business, $day, $marks, $reason, $userId) {
            $employees = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey(array_keys($marks))->with(['shift', 'party'])->orderBy('id')->get();
            $rows = HrAttendance::query()->withoutGlobalScope('business')->whereIn('employee_id', $employees->modelKeys())->where('day', $day)->orderBy('id')->lockForUpdate()->get()->keyBy('employee_id');
            $farm = AttendanceBook::labourOn($business, $employees, $day);
            $dayOff = array_key_exists($day, AttendanceBook::daysOff($business, $day, $day));
            $settings = HrSettings::of($business);
            $main = HrShift::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('is_default', true)->first();
            $written = 0;

            foreach ($employees as $employee) {
                $mark = $marks[(string) $employee->getKey()];
                $row = $rows[$employee->getKey()] ?? null;

                if (isset($farm[(string) $employee->getKey()]) || ! $employee->wasThereOn($day) || $row?->mark === $mark) {
                    continue;
                }

                $row ??= self::blank($employee, $day, $employee->shift ?? $main, $dayOff);
                $row->forceFill(['mark' => $mark, 'by_hand' => true]);
                self::write($row, $settings, 'sheet', $reason, $userId);
                $written++;
            }

            if ($written > 0) {
                Audit::record('hr.attendance.sheet', null, summary: __('hr_attendance.audit.sheet', ['day' => $day, 'count' => $written], 'bn'), meta: array_filter(['day' => $day, 'rows' => $written, 'reason' => $reason]), business: $business);
            }

            return $written;
        });
    }

    /**
     * Mark "auto" works it out from the times.
     *
     * @param  array{mark: string, in: ?string, out: ?string, note: ?string}  $data  times as 09:05
     *
     * @throws HrException month_closed, day_to_come, day_too_old, reason_needed, not_there, farm_day, time_to_come, too_long
     */
    public static function day(Employee $employee, string $day, array $data, ?string $reason, string $userId): HrAttendance
    {
        $business = $employee->business;
        self::mayChange($business, $day, $reason);

        return self::inMonth($business, $day, function () use ($business, $employee, $day, $data, $reason, $userId) {
            if (! $employee->wasThereOn($day)) {
                throw new HrException('not_there', ['name' => $employee->displayName()], 'mark');
            }

            if (AttendanceBook::labourOn($business, collect([$employee]), $day) !== []) {
                throw new HrException('farm_day', [], 'mark');
            }

            $shift = AttendanceBook::shiftOf($employee);
            $row = HrAttendance::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->where('day', $day)->lockForUpdate()->first()
                ?? self::blank($employee, $day, $shift, array_key_exists($day, AttendanceBook::daysOff($business, $day, $day)));
            [$in, $out] = ShiftMath::typed($day, $data['in'], $data['out'], $shift);

            if (($out ?? $in)?->greaterThan(Carbon::now()->addMinute())) {
                throw new HrException('time_to_come', [], $out ? 'out' : 'in');
            }

            if ($in !== null && $out !== null && ShiftMath::minutes($in, $out) > 60 * (int) HrSettings::get('longest_hours')) {
                throw new HrException('too_long', ['hours' => Display::number((int) HrSettings::get('longest_hours'))], 'out');
            }

            // A time that is typed over is no longer the employee's own press.
            $same = fn (?Carbon $a, ?Carbon $b) => ShiftMath::clock($a) === ShiftMath::clock($b) && $a?->toDateString() === $b?->toDateString();
            $row->forceFill([
                'by_hand' => $data['mark'] !== 'auto', 'note' => $data['note'],
                ...($same($row->in_at, $in) ? [] : ['in_at' => $in, 'self_in' => false]),
                ...($same($row->out_at, $out) ? [] : ['out_at' => $out, 'self_out' => false]),
            ]);
            $data['mark'] === 'auto' || $row->mark = $data['mark'];
            $changed = self::write($row, HrSettings::of($business), 'day', $reason, $userId);

            if ($changed !== null) {
                Audit::record('hr.attendance.changed', $row, summary: __('hr_attendance.audit.day', ['name' => $employee->auditLabel(), 'day' => $day], 'bn'), changes: Audit::compare((array) $changed->old, $changed->new), meta: array_filter(['reason' => $reason]), business: $business);
            }

            return $row;
        });
    }

    /** "I am here". @throws HrException self_off, self_state, self_leave, already_in, farm_day, month_closed, code_* */
    public static function selfIn(Employee $employee, ?string $code, string $userId): HrAttendance
    {
        $business = $employee->business;
        self::maySelf($employee, $code);
        $shift = AttendanceBook::shiftOf($employee);
        $day = self::selfDay($employee, $shift);

        return self::inMonth($business, $day, function () use ($business, $employee, $shift, $day, $userId) {
            $row = HrAttendance::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->where('day', $day)->lockForUpdate()->first();

            if ($row?->in_at !== null || self::openRow($employee) !== null) {
                throw new HrException('already_in', [], 'self');
            }

            if ($row?->mark === 'leave') {
                throw new HrException('self_leave', [], 'self');
            }

            if (AttendanceBook::labourOn($business, collect([$employee]), $day) !== []) {
                throw new HrException('farm_day', [], 'self');
            }

            $row ??= self::blank($employee, $day, $shift, array_key_exists($day, AttendanceBook::daysOff($business, $day, $day)));
            // Somebody marked away who comes after all is judged by the clock; a mark of coming that the owner gave stays.
            $row->forceFill(['in_at' => Carbon::now()->startOfSecond(), 'self_in' => true, 'by_hand' => $row->exists && $row->by_hand && $row->came()]);
            self::write($row, HrSettings::of($business), 'self_in', null, $userId);

            return $row;
        });
    }

    /** "I am leaving". @throws HrException self_off, self_state, not_in, month_closed, code_* */
    public static function selfOut(Employee $employee, ?string $code, string $userId): HrAttendance
    {
        self::maySelf($employee, $code);
        $open = self::openRow($employee) ?? throw new HrException('not_in', [], 'self');

        return self::inMonth($employee->business, $open->day->toDateString(), function () use ($employee, $open, $userId) {
            $row = HrAttendance::query()->withoutGlobalScope('business')->whereKey($open->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->isOpen()) {
                throw new HrException('not_in', [], 'self');
            }

            $row->forceFill(['out_at' => Carbon::now()->startOfSecond()->max($row->in_at->copy()->addSecond()), 'self_out' => true]);
            self::write($row, HrSettings::of($employee->business), 'self_out', null, $userId);

            return $row;
        });
    }

    /**
     * M79.03 An approved leave: "leave" on whole days, "half" on a day with
     * half a day's leave; days to come too. Added by hand (batch 19); called
     * by App\Modules\HrLeave\Support\Leaves inside its transaction.
     *
     * @param  array<string, int>  $days  day => half days of leave (1 or 2)
     * @return array<string, ?string> day => the mark before, null when there was none
     *
     * @throws HrException month_closed, farm_on, leave_came
     */
    public static function leave(Employee $employee, array $days, string $userId): array
    {
        ksort($days);
        $business = $employee->business;

        return self::inMonths($business, array_keys($days), function () use ($business, $employee, $days, $userId) {
            $rows = self::rowsOf($employee, array_keys($days));
            $off = AttendanceBook::daysOff($business, (string) array_key_first($days), (string) array_key_last($days));
            $shift = AttendanceBook::shiftOf($employee);
            $settings = HrSettings::of($business);
            $was = [];

            foreach ($days as $day => $halves) {
                $row = $rows[$day] ?? null;
                $was[$day] = $row?->mark;

                if ($day <= Employees::today() && AttendanceBook::labourOn($business, collect([$employee]), $day) !== []) {
                    throw new HrException('farm_on', ['day' => Display::date(Carbon::parse($day))], 'leave');
                }

                if ($halves === 2 && $row?->came()) {
                    throw new HrException('leave_came', ['day' => Display::date(Carbon::parse($day))], 'leave');
                }

                if ($halves === 1 && $row?->mark === 'leave') {
                    continue;
                }

                $row ??= self::blank($employee, $day, $shift, array_key_exists($day, $off));
                $row->forceFill(['mark' => $halves === 2 ? 'leave' : 'half', 'by_hand' => true]);
                self::write($row, $settings, 'leave', null, $userId);
            }

            return $was;
        });
    }

    /**
     * The leave is taken back: each day says again what it said before. A day
     * changed since then stays as it is; one that had no mark has none again.
     *
     * @param  array<string, array{halves: int, was: ?string}>  $days
     *
     * @throws HrException month_closed
     */
    public static function unleave(Employee $employee, array $days, string $userId): void
    {
        ksort($days);

        self::inMonths($employee->business, array_keys($days), function () use ($employee, $days, $userId) {
            $rows = self::rowsOf($employee, array_keys($days));
            $settings = HrSettings::of($employee->business);

            foreach ($days as $day => ['halves' => $halves, 'was' => $was]) {
                $row = $rows[$day] ?? null;
                $given = $halves === 2 ? 'leave' : 'half';

                if ($row === null || $row->mark !== $given || $was === $given) {
                    continue;
                }

                if ($was === null && $row->in_at === null) {
                    // With its history; the change log says who took the leave back.
                    $row->delete();

                    continue;
                }

                // Pressed "I am here" since: the times decide again.
                $row->forceFill($was === null ? ['by_hand' => false] : ['mark' => $was, 'by_hand' => true]);
                self::write($row, $settings, 'leave', null, $userId);
            }
        });
    }

    /** @param list<string> $days @return \Illuminate\Support\Collection<string, HrAttendance> day => the held row */
    private static function rowsOf(Employee $employee, array $days): \Illuminate\Support\Collection
    {
        return HrAttendance::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->whereIn('day', $days)->orderBy('id')->lockForUpdate()->get()->keyBy(fn (HrAttendance $r) => $r->day->toDateString());
    }

    /** As inMonth(), for days of several months, held in order. @param list<string> $days @throws HrException month_closed */
    private static function inMonths(Business $business, array $days, \Closure $do): mixed
    {
        return DB::transaction(function () use ($business, $days, $do) {
            foreach (array_unique(array_map(fn ($day) => substr($day, 0, 7), $days)) as $month) {
                if (self::lockMonth($business, $month)->isClosed()) {
                    throw new HrException('month_closed', ['month' => MonthClose::label($month)], 'leave');
                }
            }

            return $do();
        });
    }

    /** The day an employee came and has not left yet; one forgotten (hours after the shift) does not count. */
    public static function openRow(Employee $employee): ?HrAttendance
    {
        $row = HrAttendance::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->whereNotNull('in_at')->whereNull('out_at')->orderByDesc('in_at')->first();
        $until = $row?->shift_ends_at?->copy()->addHours((int) HrSettings::get('open_hours')) ?? $row?->in_at->copy()->addHours((int) HrSettings::get('longest_hours'));

        return $until?->isFuture() ? $row : null;
    }

    /** Which day "I am here" stands on now: last night's while a night shift goes on, else today. */
    public static function selfDay(Employee $employee, ?HrShift $shift): string
    {
        $today = Employees::today();
        $yesterday = Carbon::parse($today)->subDay()->toDateString();

        if ($shift !== null && ShiftMath::overnight($shift->starts_at, $shift->ends_at) && $employee->wasThereOn($yesterday)
            && Carbon::now()->lessThan(ShiftMath::window($shift, $yesterday)[1])
            && ! HrAttendance::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->where('day', $yesterday)->whereNotNull('in_at')->exists()) {
            return $yesterday;
        }

        return $today;
    }

    /** Oldest day that can still be put right. */
    public static function oldest(Business $business): string
    {
        return Carbon::parse(Employees::today())->subDays((int) HrSettings::of($business)['edit_days'])->toDateString();
    }

    /** @throws HrException */
    private static function mayChange(Business $business, string $day, ?string $reason): void
    {
        $today = Employees::today();

        if ($day > $today) {
            throw new HrException('day_to_come', [], 'day');
        }

        if ($day < self::oldest($business)) {
            throw new HrException('day_too_old', ['days' => Display::number((int) HrSettings::of($business)['edit_days'])], 'day');
        }

        if ($day < $today && blank($reason)) {
            throw new HrException('reason_needed', [], 'reason');
        }
    }

    /** @throws HrException */
    private static function maySelf(Employee $employee, ?string $code): void
    {
        $settings = HrSettings::of($employee->business);

        if (! $settings['self_check']) {
            throw new HrException('self_off', [], 'self');
        }

        if ($employee->state !== Employee::WORKING || ! $employee->wasThereOn(Employees::today())) {
            throw new HrException('self_state', ['state' => $employee->stateLabel()], 'self');
        }

        if ($settings['self_code']) {
            ShopCode::check($employee->business, $code, (string) $employee->getKey());
        }
    }

    /** @throws HrException month_closed */
    private static function inMonth(Business $business, string $day, \Closure $do): mixed
    {
        return DB::transaction(function () use ($business, $day, $do) {
            if (self::lockMonth($business, substr($day, 0, 7))->isClosed()) {
                throw new HrException('month_closed', ['month' => Display::digits(substr($day, 5, 2).'-'.substr($day, 0, 4))], 'day');
            }

            return $do();
        });
    }

    /** The month's own row, made when it is not there, held until the end of the transaction. */
    public static function lockMonth(Business $business, string $month): HrMonth
    {
        DB::table('hr_months')->insertOrIgnore(['id' => (string) \Illuminate\Support\Str::uuid7(), 'business_id' => $business->getKey(), 'month' => $month, 'created_at' => now(), 'updated_at' => now()]);

        return HrMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('month', $month)->lockForUpdate()->firstOrFail();
    }

    private static function blank(Employee $employee, string $day, ?HrShift $shift, bool $dayOff): HrAttendance
    {
        $row = new HrAttendance;
        $row->forceFill(['business_id' => $employee->business_id, 'employee_id' => $employee->getKey(), 'day' => $day, 'mark' => 'present']);
        ShiftMath::stamp($row, $shift, $dayOff);

        return $row;
    }

    /** Save with its history; null when nothing that counts changed. @param array<string, mixed> $settings */
    private static function write(HrAttendance $row, array $settings, string $way, ?string $reason, string $userId): ?HrAttendanceChange
    {
        $old = $row->exists ? self::facts(HrAttendance::query()->withoutGlobalScope('business')->findOrFail($row->getKey())) : null;
        ShiftMath::judge($row, $settings);
        $new = self::facts($row);

        if ($old === $new) {
            return null;
        }

        $row->forceFill(['updated_by' => $userId, ...($row->exists ? [] : ['created_by' => $userId])])->save();
        $change = new HrAttendanceChange;
        $change->forceFill(['business_id' => $row->business_id, 'hr_attendance_id' => $row->getKey(), 'way' => $way, 'old' => $old, 'new' => $new, 'reason' => $reason, 'user_id' => $userId, 'created_at' => now()])->save();

        return $change;
    }

    /** @return array{mark: string, in_at: ?string, out_at: ?string, note: ?string} */
    private static function facts(HrAttendance $row): array
    {
        return ['mark' => (string) $row->mark, 'in_at' => $row->in_at?->utc()->toIso8601String(), 'out_at' => $row->out_at?->utc()->toIso8601String(), 'note' => $row->note];
    }
}
