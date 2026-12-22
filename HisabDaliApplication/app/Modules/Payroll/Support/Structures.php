<?php

namespace App\Modules\Payroll\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\MonthClose;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayStructure;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.04 The only writer of pay_structures. New pay is a new row with the
 * first day it counts from; the row before stays and ends by itself the day
 * before. A row that was wrong is taken back with a reason. Nothing can
 * begin (or be taken back) inside a month whose salary is approved for that
 * employee: what is different goes into a later month by hand. Nobody but
 * the owner writes their own pay.
 *
 * The change log says who changed whose pay and which parts, never the
 * amounts: more people read the log than may see salaries. The amounts are
 * the rows themselves. Added by hand (batch 19).
 */
final class Structures
{
    /**
     * @param  array<string, mixed>  $data  as PayStructureRequest::terms()
     *
     * @throws PayrollException own, month_paid, same_day
     */
    public static function add(Employee $employee, string $startsOn, array $data, ?string $note, string $userId): PayStructure
    {
        return self::under($employee, function () use ($employee, $startsOn, $data, $note, $userId) {
            self::notOwn($employee, $userId, 'starts_on');
            self::mayStart($employee, $startsOn);

            if (PayStructure::query()->withoutGlobalScope('business')->standing()->where('employee_id', $employee->getKey())->where('starts_on', $startsOn)->exists()) {
                throw new PayrollException('same_day', ['name' => $employee->displayName(), 'day' => Display::date(\Illuminate\Support\Carbon::parse($startsOn))], 'starts_on');
            }

            $before = self::on($employee, $startsOn);
            $row = new PayStructure;
            $row->forceFill($data + ['business_id' => $employee->business_id, 'employee_id' => $employee->getKey(), 'starts_on' => $startsOn, 'note' => $note, 'created_by' => $userId])->save();
            self::tellHr($employee);
            Audit::record('hr.salary.structure_added', $employee, summary: __('payroll.audit.structure_added', ['name' => $employee->auditLabel()], 'bn'),
                meta: ['from' => $startsOn, 'parts' => self::different($before, $row), 'structure' => (string) $row->getKey()], business: (string) $employee->business_id);

            return $row;
        });
    }

    /** @throws PayrollException own, month_paid, taken_back */
    public static function takeBack(PayStructure $structure, string $reason, string $userId): void
    {
        $employee = $structure->employee()->with(['party', 'business'])->firstOrFail();

        self::under($employee, function () use ($structure, $employee, $reason, $userId) {
            $row = PayStructure::query()->withoutGlobalScope('business')->whereKey($structure->getKey())->lockForUpdate()->firstOrFail();

            if ($row->taken_back_at !== null) {
                throw new PayrollException('taken_back', [], 'reason');
            }

            self::notOwn($employee, $userId, 'reason');
            self::mayStart($employee, $row->starts_on->toDateString(), 'reason');
            $row->forceFill(['taken_back_at' => now(), 'taken_back_by' => $userId, 'taken_back_reason' => $reason])->save();
            self::tellHr($employee);
            Audit::record('hr.salary.structure_taken_back', $employee, summary: __('payroll.audit.structure_taken_back', ['name' => $employee->auditLabel()], 'bn'),
                meta: ['from' => $row->starts_on->toDateString(), 'reason' => $reason, 'structure' => (string) $row->getKey()], business: (string) $employee->business_id);
        });
    }

    /**
     * The same pay for others from a day on. Who has something from that day
     * already, or was paid for that month, is left as they are and named.
     *
     * @param  list<string>  $employeeIds
     * @return array{done: int, left_out: list<string>}
     */
    public static function copy(PayStructure $from, array $employeeIds, string $startsOn, string $userId): array
    {
        $out = ['done' => 0, 'left_out' => []];
        $terms = array_diff_key($from->terms(), ['id' => true]);

        foreach (Employee::query()->withoutGlobalScope('business')->where('business_id', $from->business_id)->whereKey($employeeIds)->where('state', '<>', Employee::LEFT)->with(['party', 'business'])->orderBy('id')->get() as $employee) {
            try {
                self::add($employee, max($startsOn, $employee->joined_on->toDateString()), $terms, $from->note, $userId);
                $out['done']++;
            } catch (PayrollException) {
                $out['left_out'][] = $employee->displayName();
            }
        }

        return $out;
    }

    /** What counts on a day, or null. */
    public static function on(Employee $employee, string $day): ?PayStructure
    {
        return PayStructure::query()->withoutGlobalScope('business')->standing()->where('employee_id', $employee->getKey())->where('starts_on', '<=', $day)->orderByDesc('starts_on')->first();
    }

    /**
     * What counts on a day for many. @param list<string> $employeeIds
     *
     * @return Collection<string, PayStructure> by employee id
     */
    public static function onDay(Business $business, array $employeeIds, string $day): Collection
    {
        return PayStructure::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->whereIn('employee_id', $employeeIds)->where('starts_on', '<=', $day)
            ->orderBy('starts_on')->get()->keyBy(fn (PayStructure $s) => (string) $s->employee_id);
    }

    /** A whole month's pay in paisa as it stands on a day (for the limit of an advance), or null when none is written. */
    public static function monthPay(Business $business, Employee $employee, string $day): ?int
    {
        $row = self::on($employee, $day);

        return $row === null ? null : PayMath::wholeMonth($row->terms(), PayrollSettings::of($business))['gross'];
    }

    /** All that stands for many up to a day, oldest first. @param list<string> $employeeIds @return array<string, list<PayStructure>> */
    public static function until(Business $business, array $employeeIds, string $day): array
    {
        return PayStructure::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->whereIn('employee_id', $employeeIds)->where('starts_on', '<=', $day)
            ->orderBy('starts_on')->get()->groupBy(fn (PayStructure $s) => (string) $s->employee_id)->map(fn ($rows) => $rows->values()->all())->all();
    }

    /** Nobody but the owner sets or changes their own pay. @throws PayrollException own */
    public static function notOwn(Employee $employee, string $userId, string $field = 'run'): void
    {
        if ((string) $employee->business()->value('owner_id') !== $userId && $employee->membership()->where('user_id', $userId)->exists()) {
            throw new PayrollException('own', [], $field);
        }
    }

    /** @throws PayrollException month_paid */
    private static function mayStart(Employee $employee, string $day, string $field = 'starts_on'): void
    {
        $last = PayRun::query()->withoutGlobalScope('business')->where('business_id', $employee->business_id)->where('kind', 'salary')->where('state', PayRun::APPROVED)
            ->whereHas('lines', fn ($q) => $q->where('employee_id', $employee->getKey())->where('gross_paisa', '>', 0))->max('month');

        if ($last !== null && substr($day, 0, 7) <= $last) {
            throw new PayrollException('month_paid', ['month' => MonthClose::label($last)], $field);
        }
    }

    /** The kind on the employee's page follows what is paid today. */
    private static function tellHr(Employee $employee): void
    {
        $now = self::on($employee, Employees::today());
        $now === null || Employees::payKind($employee, $now->kind);
    }

    /** @return list<string> the parts that are not the same */
    private static function different(?PayStructure $before, PayStructure $after): array
    {
        return array_values(array_filter(['kind', 'basic_paisa', 'allowances', 'pieces', 'over_way', 'over_times', 'over_paisa', 'commission_from', 'commission_bp', 'absence_by'],
            fn ($k) => $before === null || PayMath::plain($before->getAttribute($k)) !== PayMath::plain($after->getAttribute($k))));
    }

    private static function under(Employee $employee, \Closure $do): mixed
    {
        return DB::transaction(function () use ($employee, $do) {
            // The same order as Employees: business, then the employee.
            Business::query()->whereKey($employee->business_id)->lockForUpdate()->first();
            Employee::query()->withoutGlobalScope('business')->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();

            return $do();
        });
    }
}
