<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\PayMath;
use App\Modules\Payroll\Support\PayrollException;
use App\Modules\StaffFunds\Models\SalaryTaxYear;
use App\Modules\StaffFunds\Models\StaffPfMember;
use App\Modules\StaffFunds\Models\StaffTaxRow;
use App\Support\Display;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.10 What a salary sheet keeps back. Payroll asks here, and only here:
 *
 *  - ways(): for each employee what is kept of their pay (tax, and their
 *    part of the provident fund), as a sum over the finished pay; nothing
 *    for anybody while both parts are off, so such a sheet is as before;
 *  - approved(): the rows of the tax and of the fund's register, written in
 *    the transaction that writes the books (PayPosting);
 *  - reversed(): those rows are undone; refused while the tax was deposited
 *    or the money of the fund has gone on.
 *
 * Only a monthly salary keeps something; a bonus paid by itself is income
 * of the year and evens out with the next salary. Added by hand (batch 26).
 */
final class SalaryKept
{
    /**
     * @param  Collection<int, Employee>  $people
     * @param  array<string, array<string, mixed>>  $inputs  what was typed: tax_paisa changes the tax of the month
     * @return array<string, Closure(int, int, int): array{items: list<array<string, mixed>>, facts: array<string, mixed>, warnings: list<array<string, mixed>>}> by employee id; called with gross, cut and basic
     */
    public static function ways(Business $business, PayRun $run, Collection $people, array $inputs): array
    {
        $set = FundSettings::of($business);
        $month = (string) $run->month;

        // Without a sheet (the last days in a final settlement, M79.11) nothing is kept here.
        if (! $run->exists || $run->kind !== 'salary' || $people->isEmpty() || ((int) $set['tax_on'] !== 1 && (int) $set['pf_on'] !== 1)) {
            return [];
        }

        $plan = (int) $set['tax_on'] === 1 ? SalaryTax::plan($business, $month, $people, (string) $run->getKey()) : null;
        $members = (int) $set['pf_on'] === 1 ? self::members($business, $people, $month, (int) $set['pf_min_months']) : [];
        $out = [];

        foreach ($people as $employee) {
            $id = (string) $employee->getKey();
            $one = $plan['people'][$id] ?? null;
            $taxed = (bool) ($one['card'] ?? null)?->is_on;
            $typed = isset($inputs[$id]['tax_paisa']) ? (int) $inputs[$id]['tax_paisa'] : null;

            if (! $taxed && ! isset($members[$id])) {
                continue;
            }

            $out[$id] = function (int $gross, int $cut, int $basic) use ($taxed, $typed, $plan, $one, $set, $members, $id): array {
                $items = $facts = $warnings = [];

                if ($taxed && $plan['rules'] === null) {
                    $warnings[] = ['key' => 'tax_no_year'];
                } elseif ($taxed) {
                    $facts['tax_year'] = (string) $plan['rules']->getKey();
                    $items[] = ['key' => 'tax', 'side' => 'kept', 'amount' => $typed ?? SalaryTax::sums($plan['rules'], $one, max(0, $gross - $cut))['month']];
                    $typed !== null && $facts['tax_typed'] = 1;
                }

                if (isset($members[$id])) {
                    $facts['pf_business'] = PayMath::share($basic, (int) $set['pf_business_bp'], 10000);
                    $items[] = ['key' => 'pf', 'side' => 'kept', 'amount' => PayMath::share($basic, (int) $set['pf_own_bp'], 10000)];
                }

                return ['items' => $items, 'facts' => $facts, 'warnings' => $warnings];
            };
        }

        return $out;
    }

    /** Everybody who takes part in the fund at the end of that month (or on their last day) and is here long enough. @param Collection<int, Employee> $people @return array<string, true> */
    public static function members(Business $business, Collection $people, string $month, int $minMonths): array
    {
        [, $to] = AttendanceBook::span($month);
        $rows = StaffPfMember::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('employee_id', $people->modelKeys())->where('from_on', '<=', $to)->get()->groupBy(fn (StaffPfMember $m) => (string) $m->employee_id);
        $out = [];

        foreach ($people as $employee) {
            $id = (string) $employee->getKey();
            $day = $employee->left_on !== null ? min($to, $employee->left_on->toDateString()) : $to;

            if (isset($rows[$id]) && $rows[$id]->contains(fn (StaffPfMember $m) => $m->from_on->toDateString() <= $day && ($m->until_on === null || $m->until_on->toDateString() >= $day)) && ServiceTime::months($employee, $day) >= $minMonths) {
                $out[$id] = true;
            }
        }

        return $out;
    }

    /** Inside the approval of a sheet, after its books. @param Collection<string, PayLine> $lines */
    public static function approved(Business $business, PayRun $run, Collection $lines, string $day, string $userId): void
    {
        $taxed = $lines->filter(fn (PayLine $l) => isset($l->facts['funds']['tax_year']));

        if ($taxed->isNotEmpty()) {
            self::holdMonth($business, (string) $run->month);
            $people = Employee::query()->withoutGlobalScope('business')->whereKey($taxed->pluck('employee_id')->all())->get();
            $plan = SalaryTax::plan($business, (string) $run->month, $people, (string) $run->getKey());

            foreach ($taxed as $line) {
                $pay = $line->gross_paisa - $line->cut_paisa;
                $row = new StaffTaxRow;
                $row->forceFill([
                    'business_id' => $business->getKey(), 'employee_id' => $line->employee_id, 'pay_run_id' => $run->getKey(), 'salary_tax_year_id' => $line->facts['funds']['tax_year'], 'income_year' => $plan['year'], 'month' => $run->month,
                    'pay_paisa' => $pay, 'tax_paisa' => self::item($line, 'tax'), 'sums' => (string) json_encode(SalaryTax::sums($plan['rules'], $plan['people'][(string) $line->employee_id], $pay)),
                ])->save();
            }

            SalaryTaxYear::query()->whereKey($plan['rules']->getKey())->whereNull('used_at')->update(['used_at' => now()]);
        }

        foreach ($lines as $line) {
            $own = self::item($line, 'pf');
            $theirs = (int) ($line->facts['funds']['pf_business'] ?? 0);
            $own + $theirs > 0 && PfBook::write($business, (string) $line->employee_id, (string) $line->party_id, ['kind' => 'salary', 'day' => $day, 'own_paisa' => $own, 'business_paisa' => $theirs, 'pay_run_id' => $run->getKey(), 'batch' => (string) $run->getKey()], $userId);
        }
    }

    /** Inside the reversal of a sheet, before its books. @throws PayrollException tax_deposited, fund_moved */
    public static function reversed(Business $business, PayRun $run): void
    {
        if ((int) $run->kept_paisa === 0 && ! StaffTaxRow::query()->withoutGlobalScope('business')->where('pay_run_id', $run->getKey())->exists() && ! PfBook::hasRun((string) $run->getKey())) {
            return;
        }

        self::holdMonth($business, (string) $run->month);
        $mine = StaffTaxRow::query()->withoutGlobalScope('business')->standing()->where('pay_run_id', $run->getKey());

        if ((int) (clone $mine)->sum('tax_paisa') > TaxDeposits::left($business, (string) $run->month)) {
            throw new PayrollException('tax_deposited');
        }

        $mine->update(['undone_at' => now()]);
        $short = PfBook::undoRun($business, (string) $run->getKey());

        if ($short !== []) {
            throw new PayrollException('fund_moved', ['names' => implode(', ', array_slice($short, 0, 5)), 'count' => Display::number(count($short))]);
        }
    }

    /** Deposits, approvals and reversals of a month, one after the other. */
    public static function holdMonth(Business $business, string $month): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['staff_tax.'.$business->getKey().'.'.$month]);
    }

    public static function item(PayLine $line, string $key): int
    {
        return (int) array_sum(array_column(array_filter($line->side('kept'), fn ($i) => $i['key'] === $key), 'amount'));
    }
}
