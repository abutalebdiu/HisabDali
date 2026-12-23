<?php

namespace App\Modules\Payroll\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\MonthClose;
use App\Modules\HrLeave\Support\LeaveBook;
use App\Modules\Payroll\Models\PayBonus;
use App\Modules\Payroll\Models\PayChange;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\StaffMoney\Support\Advances;
use App\Support\BanglaInput;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * M79.05 Brings together what the pay of a month is made of (pay structures,
 * attendance, leave, own sales, bonuses, what was typed, instalments) and
 * lets PayMath do the sums. Writes nothing; PayRuns keeps the result.
 * Added by hand (batch 19).
 */
final class PayWork
{
    /**
     * Every line of a run as it should be now, or only this employee's.
     *
     * @return array<string, array{employee: Employee, line: array<string, mixed>, inputs: array<string, mixed>, pay_kind: ?string}> by employee id
     */
    public static function lines(Business $business, PayRun $run, ?string $only = null): array
    {
        $inputs = PayLine::query()->withoutGlobalScope('business')->where('pay_run_id', $run->getKey())->get(['employee_id', 'inputs'])->mapWithKeys(fn (PayLine $l) => [(string) $l->employee_id => (array) $l->inputs])->all();
        $changes = [];

        foreach (PayChange::query()->withoutGlobalScope('business')->where('pay_run_id', $run->getKey())->whereNull('removed_at')->orderBy('created_at')->orderBy('id')->get() as $change) {
            $changes[(string) $change->employee_id][] = ['kind' => $change->kind, 'amount' => (int) $change->amount_paisa, 'reason' => (string) $change->reason];
        }

        return $run->kind === 'bonus' ? self::bonusLines($business, $run, $inputs, $changes, $only) : self::salaryLines($business, $run, $inputs, $changes, $only);
    }

    /**
     * Batch 26 (M79.11): one person's salary of a month as it would be, for the final settlement of somebody who leaves; no
     * sheet is needed, and the month may still be open. The employee is taken as given (a last day that is only planned counts).
     *
     * @return array<string, mixed> as PayMath::line()
     */
    public static function ofOne(Business $business, Employee $employee, string $month): array
    {
        $run = (new PayRun)->forceFill(['business_id' => $business->getKey(), 'kind' => 'salary', 'month' => $month]);

        return self::salaryLines($business, $run, [], [], null, new \Illuminate\Database\Eloquent\Collection([$employee->loadMissing(['party', 'post'])]))[(string) $employee->getKey()]['line'];
    }

    /** @param array<string, array<string, mixed>> $inputs @param array<string, list<array<string, mixed>>> $changes @return array<string, array<string, mixed>> */
    private static function salaryLines(Business $business, PayRun $run, array $inputs, array $changes, ?string $only, ?\Illuminate\Database\Eloquent\Collection $people = null): array
    {
        $month = (string) $run->month;
        [$from, $to] = AttendanceBook::span($month);
        // Batch 26 (M79.11): whose days of this month a final settlement has paid is not on the sheet again.
        $people ??= MonthClose::people($business, $month)->when($only, fn ($all) => $all->where('id', $only)->values())->whereNotIn('id', \App\Modules\StaffLeaving\Support\Settlements::paidHere($business, $month))->values();
        $ids = array_map('strval', $people->modelKeys());
        $rules = PayrollSettings::of($business);
        $calendar = array_map(fn ($d) => $d->toDateString(), CarbonPeriod::create($from, $to)->toArray());
        $days = AttendanceBook::days($business, $ids, $month);
        $off = AttendanceBook::daysOff($business, $from, $to);
        $leave = LeaveBook::month($business, $ids, $month);
        $structures = Structures::until($business, $ids, $to);
        $bonuses = Bonuses::withSalary($business, $people, $month);
        $advances = Advances::due($business, $ids, $month);
        $logins = Membership::query()->withoutGlobalScope('business')->whereKey($people->pluck('membership_id')->filter()->values()->all())->pluck('user_id', 'id');
        // Batch 26 (M79.10): tax and the provident fund, where the business has them on.
        $kept = \App\Modules\StaffFunds\Support\SalaryKept::ways($business, $run, $people, $inputs);
        $out = [];

        foreach ($people as $employee) {
            $id = (string) $employee->getKey();
            $userId = $employee->membership_id === null ? null : ($logins[$employee->membership_id] ?? null);
            [$parts, $without] = self::parts($employee, $calendar, $days[$id] ?? [], $structures[$id] ?? []);

            foreach ($parts as $i => $part) {
                $parts[$i]['sales'] = match (true) {
                    $part['terms']['kind'] !== 'commission' => 0,
                    // Batch 26: nothing sold with their login counts while the salon's services do (M42.04).
                    $part['terms']['commission_from'] === 'salon' => 0,
                    $part['terms']['commission_from'] === 'sales' && $userId !== null => self::ownSales($business, (string) $userId, $part['from'], $part['to']),
                    default => null,
                };
            }

            $parts = \App\Modules\SalonCommission\Support\PaySalon::into($parts, $id);
            $line = PayMath::line([
                'month_days' => count($calendar), 'working_days' => count(array_filter($calendar, fn ($d) => ! ($days[$id][$d]['off'] ?? array_key_exists($d, $off)))), 'no_structure_days' => $without,
                'parts' => $parts, 'leave' => $leave[$id] ?? ['paid_halves' => 0, 'unpaid_halves' => 0, 'unnamed_halves' => 0], 'rules' => $rules, 'inputs' => $inputs[$id] ?? [],
                'changes' => $changes[$id] ?? [], 'bonuses' => $bonuses[$id]['give'] ?? [], 'advances' => array_map(self::numbered(...), $advances[$id] ?? []), 'kept' => $kept[$id] ?? null,
            ]);
            $employee->state === Employee::ON_LEAVE && $line['warnings'][] = ['key' => 'on_leave'];
            array_push($line['warnings'], ...($bonuses[$id]['warnings'] ?? []));
            array_push($line['warnings'], ...\App\Modules\SalonCommission\Support\PaySalon::warnings($parts, $id, $month));
            $line['facts']['parts'] = array_map(fn ($p) => ['from' => $p['from'], 'to' => $p['to'], 'structure' => (string) $p['terms']['id'], 'kind' => $p['terms']['kind'], 'basic_paisa' => (int) $p['terms']['basic_paisa']], $parts);
            $out[$id] = ['employee' => $employee, 'line' => $line, 'inputs' => $inputs[$id] ?? [], 'pay_kind' => $parts === [] ? null : $parts[array_key_last($parts)]['terms']['kind']];
        }

        return $out;
    }

    /** @param array<string, array<string, mixed>> $inputs @param array<string, list<array<string, mixed>>> $changes @return array<string, array<string, mixed>> */
    private static function bonusLines(Business $business, PayRun $run, array $inputs, array $changes, ?string $only): array
    {
        /** @var PayBonus $bonus */
        $bonus = $run->bonus()->firstOrFail();
        $out = [];

        foreach (Bonuses::for($business, $bonus) as $id => $row) {
            if ($only !== null && $id !== $only) {
                continue;
            }

            $line = PayMath::line([
                'month_days' => 0, 'working_days' => 0, 'no_structure_days' => 0, 'parts' => [], 'leave' => ['paid_halves' => 0, 'unpaid_halves' => 0, 'unnamed_halves' => 0], 'rules' => PayrollSettings::of($business),
                'inputs' => [], 'changes' => $changes[$id] ?? [], 'bonuses' => array_filter([['id' => (string) $bonus->getKey(), 'name' => (string) $bonus->name, 'amount' => $row['amount']]], fn ($b) => $b['amount'] > 0), 'advances' => [],
            ]);
            array_push($line['warnings'], ...$row['warnings']);
            $out[$id] = ['employee' => $row['employee'], 'line' => $line, 'inputs' => $inputs[$id] ?? [], 'pay_kind' => $row['pay_kind']];
        }

        return $out;
    }

    /**
     * The days of the month on which somebody worked here, split where their pay changed.
     *
     * @param  list<string>  $calendar
     * @param  array<string, array<string, mixed>>  $days
     * @param  list<\App\Modules\Payroll\Models\PayStructure>  $structures  oldest first
     * @return array{0: list<array<string, mixed>>, 1: int} the parts, and the days without any pay written
     */
    private static function parts(Employee $employee, array $calendar, array $days, array $structures): array
    {
        $parts = [];
        $without = 0;
        $blank = ['mark' => null, 'from' => null, 'off' => false, 'in' => null, 'out' => null, 'worked' => 0, 'over' => 0, 'late' => 0];

        foreach ($calendar as $day) {
            if (! $employee->wasThereOn($day)) {
                continue;
            }

            $now = null;

            foreach ($structures as $structure) {
                $structure->starts_on->toDateString() <= $day && $now = $structure;
            }

            if ($now === null) {
                $without++;

                continue;
            }

            $id = (string) $now->getKey();
            $parts[$id] ??= ['terms' => $now->terms(), 'days' => [], 'from' => $day, 'to' => $day];
            $parts[$id]['days'][$day] = $days[$day] ?? $blank;
            $parts[$id]['to'] = $day;
        }

        return [array_values($parts), $without];
    }

    /** The label comes in the language of the page; kept is only the number of the advance, so the slip can be read in both. @param array<string, mixed> $advance @return array<string, mixed> */
    private static function numbered(array $advance): array
    {
        return ['label' => preg_match('/[A-Z]+-\d+/', (string) BanglaInput::digits($advance['label']), $m) ? $m[0] : (string) $advance['label']] + $advance;
    }

    /**
     * What somebody sold: the sales they wrote with their own login (the
     * cashier on the bill, M14), without VAT, less what came back of them in
     * that time. Orders from the online shop are nobody's own sale. The
     * figure is read from the books: income of the sales and their returns.
     */
    public static function ownSales(Business $business, string $userId, string $from, string $to): int
    {
        return (int) DB::table('vouchers as v')
            ->join('ledger_lines as l', 'l.entry_id', '=', 'v.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->leftJoin('vouchers as sale', 'sale.id', '=', 'v.ref_voucher_id')
            ->where('v.business_id', $business->getKey())->where('v.status', 'posted')->whereBetween('v.voucher_date', [$from, $to])->where('a.account_type', 'income')
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('v.voucher_type', 'sale')->where('v.created_by', $userId)->whereNull('v.meta->seller_order'))
                ->orWhere(fn ($s) => $s->where('v.voucher_type', 'sale_return')->where('sale.created_by', $userId)->whereNull('sale.meta->seller_order')))
            ->selectRaw('coalesce(sum(l.credit), 0) - coalesce(sum(l.debit), 0) as sold')->value('sold');
    }
}
