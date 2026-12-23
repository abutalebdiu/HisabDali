<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\Employees;
use App\Modules\Payroll\Models\PayBonus;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\Bonuses;
use App\Modules\Payroll\Support\PayMath;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Modules\Payroll\Support\Structures;
use App\Modules\StaffFunds\Models\SalaryTaxYear;
use App\Modules\StaffFunds\Models\StaffTaxCard;
use App\Modules\StaffFunds\Models\StaffTaxRow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * M79.10 What tax a salary comes to. plan() reads what the sum of an income
 * year is made of for many employees at once: what approved salaries and
 * bonuses gave so far, the pay of a whole month for the months still to
 * come, bonuses already planned, and the tax kept. sums() adds the month in
 * hand and does the sum (TaxMath). Overtime, piece work and commission of
 * later months are not known; the next month evens that out. The business's
 * part of the provident fund is not counted as income: to be confirmed.
 * Writes nothing. Added by hand (batch 26).
 */
final class SalaryTax
{
    /** Kept back in the income year of today (approved salaries), in paisa; what an earlier employer kept is not in it. */
    public static function keptThisYear(Employee $employee): int
    {
        return self::kept($employee, TaxYears::of(Employees::today()));
    }

    public static function kept(Employee $employee, string $incomeYear): int
    {
        return (int) StaffTaxRow::query()->withoutGlobalScope('business')->standing()->where('employee_id', $employee->getKey())->where('income_year', $incomeYear)->sum('tax_paisa');
    }

    /**
     * Everything but the pay of the month in hand.
     *
     * @param  Collection<int, Employee>  $people
     * @param  ?string  $runId  the sheet being worked out: it is not counted as given yet
     * @return array{year: string, rules: ?SalaryTaxYear, people: array<string, array{card: ?StaffTaxCard, told: array{investment: int, income: int, tax: int}, given: int, later: int, bonuses: int, kept: int, months: int}>}
     */
    public static function plan(Business $business, string $month, Collection $people, ?string $runId = null): array
    {
        $year = TaxYears::of($month);
        [$first, $last] = TaxYears::months($year);
        $ids = $people->map(fn (Employee $e) => (string) $e->getKey())->values()->all();
        $cards = StaffTaxCard::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('employee_id', $ids)->get()->keyBy(fn (StaffTaxCard $c) => (string) $c->employee_id);
        $given = $done = $doneBonuses = [];

        foreach (PayLine::query()->withoutGlobalScope('business')->join('pay_runs', 'pay_runs.id', '=', 'pay_lines.pay_run_id')->where('pay_lines.business_id', $business->getKey())->whereIn('pay_lines.employee_id', $ids)
            ->where('pay_runs.state', PayRun::APPROVED)->whereBetween('pay_runs.month', [$first, $last])->when($runId, fn ($q) => $q->where('pay_runs.id', '<>', $runId))->toBase()
            ->get(['pay_lines.employee_id', 'pay_runs.kind', 'pay_runs.month', 'pay_runs.pay_bonus_id', 'pay_lines.gross_paisa', 'pay_lines.cut_paisa']) as $line) {
            $given[$line->employee_id] = ($given[$line->employee_id] ?? 0) + (int) $line->gross_paisa - (int) $line->cut_paisa;
            $line->kind === 'salary' ? $done[$line->employee_id][$line->month] = true : $doneBonuses[$line->pay_bonus_id] = true;
        }

        $kept = StaffTaxRow::query()->withoutGlobalScope('business')->standing()->whereIn('employee_id', $ids)->where('income_year', $year)->when($runId, fn ($q) => $q->where('pay_run_id', '<>', $runId))
            ->groupBy('employee_id')->selectRaw('employee_id, sum(tax_paisa) as n')->toBase()->pluck('n', 'employee_id');
        $later = array_values(array_filter(TaxYears::every($year), fn (string $m) => $m > $month));
        $structures = Structures::until($business, $ids, AttendanceBook::span($last)[1]);
        $rules = PayrollSettings::of($business);
        $bonuses = self::bonuses($business, $people, $month, $last, $done, $doneBonuses);
        $out = [];

        foreach ($people as $employee) {
            $id = (string) $employee->getKey();
            $card = $cards[$id] ?? null;
            $pay = 0;
            $months = 1;

            foreach ($later as $m) {
                [$from, $to] = AttendanceBook::span($m);

                if (isset($done[$id][$m]) || $employee->joined_on->toDateString() > $to || ($employee->left_on !== null && $employee->left_on->toDateString() < $from)) {
                    continue;
                }

                $months++;
                $now = null;

                foreach ($structures[$id] ?? [] as $structure) {
                    $structure->starts_on->toDateString() <= $to && $now = $structure;
                }

                $pay += $now === null ? 0 : PayMath::wholeMonth($now->terms(), $rules)['gross'];
            }

            $out[$id] = ['card' => $card, 'told' => $card?->told($year) ?? ['investment' => 0, 'income' => 0, 'tax' => 0], 'given' => $given[$id] ?? 0, 'later' => $pay, 'bonuses' => $bonuses[$id] ?? 0, 'kept' => (int) ($kept[$id] ?? 0), 'months' => $months];
        }

        return ['year' => $year, 'rules' => TaxYears::current($year), 'people' => $out];
    }

    /**
     * The whole sum of one employee, line by line, with $pay for the month in hand.
     *
     * @param  array<string, mixed>  $one  a row of plan()['people']
     * @return array<string, mixed> TaxMath::year() with now, given, later, bonuses, before, before_tax, kept, months, left, month, category, dependants, investment
     */
    public static function sums(SalaryTaxYear $rules, array $one, int $pay): array
    {
        /** @var ?StaffTaxCard $card */
        $card = $one['card'];
        $category = in_array($card?->category, SalaryTaxYear::CATEGORIES, true) ? (string) $card->category : 'general';
        $dependants = (int) ($card?->dependants ?? 0);
        $income = $one['told']['income'] + $one['given'] + $pay + $one['later'] + $one['bonuses'];
        $year = TaxMath::year($rules->toArray(), $category, $dependants, $income, $one['told']['investment']);
        $kept = $one['kept'] + $one['told']['tax'];

        return $year + [
            'before' => $one['told']['income'], 'given' => $one['given'], 'now' => $pay, 'later' => $one['later'], 'bonuses' => $one['bonuses'], 'before_tax' => $one['told']['tax'], 'kept' => $one['kept'],
            'months' => $one['months'], 'left' => $year['tax'] - $kept, 'month' => TaxMath::month($year['tax'], $kept, $one['months']), 'category' => $category, 'dependants' => $dependants, 'investment' => $one['told']['investment'],
        ];
    }

    /** The month whose salary comes next: the one after the last approved sheet of the last months, else the month that is over. */
    public static function nextMonth(Business $business): string
    {
        $today = Carbon::parse(Employees::today())->startOfMonth();
        $last = PayRun::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', 'salary')->where('state', PayRun::APPROVED)->max('month');
        $over = $today->copy()->subMonth()->format('Y-m');

        return $last !== null && $last >= $over ? Carbon::parse($last.'-01')->addMonth()->format('Y-m') : $over;
    }

    /**
     * Everybody's sum with the usual pay for that month, before there is a sheet; who has no card is worked out as "general".
     *
     * @param  Collection<int, Employee>  $people
     * @return array<string, array{employee: Employee, card: ?StaffTaxCard, sums: ?array<string, mixed>}> by employee id
     */
    public static function overview(Business $business, string $month, Collection $people): array
    {
        $plan = self::plan($business, $month, $people);
        [$from, $to] = AttendanceBook::span($month);
        $structures = Structures::onDay($business, array_map('strval', $people->modelKeys()), $to);
        $rules = PayrollSettings::of($business);
        $out = [];

        foreach ($people as $employee) {
            $id = (string) $employee->getKey();
            $there = $employee->joined_on->toDateString() <= $to && ($employee->left_on === null || $employee->left_on->toDateString() >= $from);
            $pay = $there && isset($structures[$id]) ? PayMath::wholeMonth($structures[$id]->terms(), $rules)['gross'] : 0;
            $out[$id] = ['employee' => $employee, 'card' => $plan['people'][$id]['card'], 'sums' => $plan['rules'] === null ? null : self::sums($plan['rules'], $plan['people'][$id], $pay)];
        }

        return $out;
    }

    /**
     * Bonuses of the year that are planned and not given: with the salary of
     * a later month, or a run of their own that is not approved.
     *
     * @param  Collection<int, Employee>  $people
     * @param  array<string, array<string, bool>>  $done
     * @param  array<string, bool>  $doneBonuses
     * @return array<string, int>
     */
    private static function bonuses(Business $business, Collection $people, string $month, string $last, array $done, array $doneBonuses): array
    {
        $out = [];

        foreach (PayBonus::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('cancelled_at')->whereBetween('month', [$month, $last])->orderBy('id')->get() as $bonus) {
            if ($bonus->pay_with === 'salary' ? $bonus->month === $month : isset($doneBonuses[(string) $bonus->getKey()])) {
                continue;
            }

            foreach (Bonuses::for($business, $bonus, $people) as $id => $row) {
                if ($bonus->pay_with !== 'salary' || ! isset($done[$id][$bonus->month])) {
                    $out[$id] = ($out[$id] ?? 0) + $row['amount'];
                }
            }
        }

        return $out;
    }
}
