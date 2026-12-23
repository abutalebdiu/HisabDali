<?php

namespace App\Modules\SalonCommission\Support;

use App\Models\Business;
use App\Modules\Budgets\Support\Months as MonthDays;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayStructure;
use App\Modules\Payroll\Support\Structures;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SalonCommission\Models\CommissionMonth;
use App\Modules\SalonCommission\Models\CommissionSheet;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\Staff;
use Illuminate\Support\Facades\DB;

/**
 * M42.04 What the rest of the app may ask about commission.
 *
 *     Commission::forEmployee($employeeId, '2026-12-01', '2026-12-31');  // paisa, asked by Payroll
 *     Commission::state($employeeId, '2026-12');                         // none, open, closed, here
 *
 * A person's commission of a month goes one way only (by()): with the salary,
 * when M79 is on and the pay written for that month takes its commission from
 * the salon; else by a voucher of its own. A sheet closed one way is never
 * paid the other way.
 *
 * Added by hand (batch 26).
 */
final class Commission
{
    /** The commission of an employee for the days from .. to; $whole adds what belongs to the month as a whole (by hand, late, taken back, carried on). Paisa, may be below zero. */
    public static function forEmployee(string $employeeId, string $from, string $to, bool $whole = true): int
    {
        $staff = self::staffOf($employeeId);
        $business = $staff === null ? null : Business::query()->find($staff->business_id);
        $sum = 0;

        for ($month = substr($from, 0, 7); $business !== null && $month <= substr($to, 0, 7); $month = MonthDays::add($month, 1)) {
            $sum += self::ofMonth($business, $staff, $month, max($from, MonthDays::first($month)), min($to, MonthDays::last($month)), $whole);
        }

        return $sum;
    }

    /** Is this month closed here? */
    public static function monthClosed(Business $business, string $month): bool
    {
        return CommissionMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->closed()->where('month', $month)->exists();
    }

    /** none = not on the list of the salon's staff, open = the figure can still move, closed, here = paid by a voucher of its own. */
    public static function state(string $employeeId, string $month): string
    {
        $staff = self::staffOf($employeeId);

        if ($staff === null) {
            return 'none';
        }

        $row = CommissionMonth::query()->withoutGlobalScope('business')->where('business_id', $staff->business_id)->closed()->where('month', $month)->first();

        return $row === null ? 'open' : (CommissionSheet::query()->withoutGlobalScope('business')->where('month_id', $row->getKey())->where('staff_id', $staff->getKey())->value('by') === CommissionSheet::HERE ? 'here' : 'closed');
    }

    /**
     * Which way the commission of a month goes for each of them.
     *
     * @param  iterable<SalonStaff>  $staff
     * @return array<string, string> staff id => here | salary
     */
    public static function by(Business $business, iterable $staff, string $month): array
    {
        $staff = collect($staff);
        $employees = $staff->pluck('employee_id')->filter()->map(fn ($id) => (string) $id)->values()->all();
        $structures = $employees !== [] && ModuleSwitch::on($business, 'M79') ? Structures::until($business, $employees, MonthDays::last($month)) : [];
        $first = MonthDays::first($month);

        return $staff->mapWithKeys(function (SalonStaff $s) use ($structures, $first, $month) {
            $employee = (string) $s->employee_id;
            $rows = $employee === '' ? [] : ($structures[$employee] ?? []);
            $salon = false;

            foreach ($rows as $i => $row) {
                // In force on some day of the month: the next one begins after its first day.
                $until = $rows[$i + 1] ?? null;
                $salon = $salon || (self::fromSalon($row) && ($until === null || $until->starts_on->toDateString() > $first));
            }

            return [(string) $s->getKey() => $salon || ($employee !== '' && (self::inSalary($employee, $month) ?? 0) > 0) ? CommissionSheet::SALARY : CommissionSheet::HERE];
        })->all();
    }

    /** What the approved salary of a month paid as commission of the salon; null while no salary of that month is approved for the employee. */
    public static function inSalary(string $employeeId, string $month): ?int
    {
        $items = DB::table('pay_lines as l')->join('pay_runs as r', 'r.id', '=', 'l.pay_run_id')->where('l.employee_id', $employeeId)->where('r.kind', 'salary')->where('r.month', $month)->where('r.state', PayRun::APPROVED)->value('l.items');

        return $items === null ? null : (int) collect((array) json_decode((string) $items, true))->where('key', 'commission')->where('unit', 'salon')->sum('amount');
    }

    public static function fromSalon(PayStructure $structure): bool
    {
        return $structure->kind === 'commission' && $structure->commission_from === 'salon';
    }

    /** One after the other: closing, opening, paying and rules of a business. Inside a transaction. */
    public static function lock(Business $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['salon_commission.'.$business->getKey()]);
    }

    /** Nobody but the owner writes their own rules or additions. @throws CommissionException own */
    public static function notOwn(Business $business, SalonStaff $staff, string $userId, string $field = 'form'): void
    {
        if ((string) $business->owner_id !== $userId && (string) Staff::login($staff)?->user_id === $userId) {
            throw new CommissionException('own', [], $field);
        }
    }

    private static function staffOf(string $employeeId): ?SalonStaff
    {
        return SalonStaff::query()->withoutGlobalScope('business')->where('employee_id', $employeeId)->first();
    }

    private static function ofMonth(Business $business, SalonStaff $staff, string $month, string $from, string $to, bool $whole): int
    {
        $id = (string) $staff->getKey();

        if (! self::monthClosed($business, $month)) {
            $live = Reckon::month($business, $month, $id)[$id] ?? null;

            if ($live === null) {
                return 0;
            }

            $days = array_sum(array_map(fn (array $l) => $l['kind'] === 'bill' && $l['day'] >= $from && $l['day'] <= $to ? $l['amount_paisa'] : 0, $live['lines']));
            $all = array_sum(array_map(fn (array $l) => $l['kind'] === 'bill' ? $l['amount_paisa'] : 0, $live['lines']));

            return $days + ($whole ? $live['total'] - $all : 0);
        }

        $sheet = CommissionSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('staff_id', $id)->where('month', $month)->first();

        if ($sheet === null || $sheet->by === CommissionSheet::HERE) {
            return 0;
        }

        $bills = $sheet->lines()->where('kind', 'bill')->get(['day', 'amount_paisa']);
        $days = (int) $bills->filter(fn ($l) => $l->day->toDateString() >= $from && $l->day->toDateString() <= $to)->sum('amount_paisa');

        // What a later month has settled already is not paid here a second time.
        $settled = (int) CommissionSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('staff_id', $id)->where('month', '>', $month)->orderBy('month')->value('carried_paisa');

        return $days + ($whole ? $sheet->total_paisa - (int) $bills->sum('amount_paisa') + $settled : 0);
    }
}
