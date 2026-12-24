<?php

namespace App\Modules\StaffMoney\Support;

use App\Models\Business;
use App\Modules\Funds\Support\Funds;
use App\Modules\Hr\Models\Employee;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\StaffMoney\Models\StaffAdvance;
use App\Modules\StaffMoney\Models\StaffPayment;
use App\Modules\StaffMoney\Models\StaffPaymentRun;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.09 The only writer of staff_payments: money paid to employees of what
 * they are owed, one or many in one go, all or nobody.
 *
 *     Dr 2020 Wages payable (party) / Cr cash, bank or wallet, one entry for each person
 *
 * Nobody gets more than the books owe him: the rows are held (StaffHold)
 * before the ledger is read, and the same form sent twice pays once. What is
 * meant to be more than that becomes an advance (M79.06), when asked so.
 * Each payment says which salary sheets it was for, the oldest first unless
 * it was made from a sheet. Undone with a reason. Added by hand (batch 19).
 */
final class StaffPayments
{
    /**
     * @param  array<string, int>  $amounts  employee id => paisa
     * @param  array{account_id: string, day: string, key: string, run_id?: ?string, reference?: ?string, note?: ?string}  $data
     * @param  array{instalment: int, first_month: string}|null  $more  for one person: what is over is an advance with this plan
     * @return array{payments: Collection<int, StaffPayment>, advance: ?StaffAdvance, again: bool}
     *
     * @throws StaffMoneyException|\App\Modules\Ledger\Support\PostingException account, nobody, more_than_owed, more_than_run, run_gone
     */
    public static function pay(Business $business, array $amounts, array $data, string $userId, ?array $more = null): array
    {
        $amounts = array_filter($amounts, fn (int $v) => $v > 0);
        $id = (string) $business->getKey();

        if ($amounts === [] || count($amounts) > (int) StaffMoneySettings::get('people_max')) {
            throw new StaffMoneyException('nobody', [], 'amounts');
        }

        if (! StaffBook::isMoneyAccount($id, $data['account_id'])) {
            throw new StaffMoneyException('account', [], 'account_id');
        }

        return DB::transaction(function () use ($business, $id, $amounts, $data, $userId, $more) {
            // The same form at the same moment waits here and then finds what the first one did.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['staff_payments.form.'.$data['key']]);
            $have = StaffPayment::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $data['key'])->orderBy('number')->get();
            $advance = StaffAdvance::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', $data['key'])->first();

            if ($have->isNotEmpty() || $advance !== null) {
                return ['payments' => $have, 'advance' => $advance, 'again' => true];
            }

            $people = StaffHold::people($business, array_keys($amounts));

            if ($people->count() !== count($amounts)) {
                throw new StaffMoneyException('nobody', [], 'amounts');
            }

            $owed = StaffBook::owed($id, $people->map(fn (Employee $e) => (string) $e->party_id)->values()->all());
            $runId = $data['run_id'] ?? null;
            $open = $runId === null ? [] : self::openOfRun($business, $runId);
            $made = collect();

            foreach ($people as $employeeId => $employee) {
                $amount = $amounts[$employeeId];
                $most = max(0, $owed[(string) $employee->party_id] ?? 0);

                if ($runId !== null && $amount > ($open[$employeeId] ?? 0)) {
                    throw new StaffMoneyException(isset($open[$employeeId]) ? 'more_than_run' : 'not_in_run', ['name' => $employee->displayName(), 'left' => Money::show($open[$employeeId] ?? 0)], 'amounts.'.$employeeId);
                }

                if ($amount > $most) {
                    if ($more === null || count($amounts) !== 1 || $runId !== null) {
                        throw new StaffMoneyException('more_than_owed', ['name' => $employee->displayName(), 'left' => Money::show($most)], 'amounts.'.$employeeId);
                    }

                    $advance = Advances::give($employee, ['amount' => $amount - $most, 'instalment' => $more['instalment'], 'first_month' => $more['first_month'], 'reason' => null, 'day' => $data['day'], 'account_id' => $data['account_id'], 'key' => $data['key']], $userId);
                    $amount = $most;
                }

                if ($amount > 0) {
                    $made->push(self::one($employee, $amount, $data, $userId, $runId === null ? self::share($business, $employee, $amount) : [$runId => $amount]));
                }
            }

            return ['payments' => $made, 'advance' => $advance, 'again' => false];
        });
    }

    /** A payment was a mistake: the money is back in the account, and it is owed again. @throws StaffMoneyException|\App\Modules\Ledger\Support\PostingException already_undone */
    public static function undo(StaffPayment $payment, string $reason, string $userId): StaffPayment
    {
        return DB::transaction(function () use ($payment, $reason, $userId) {
            $employee = StaffHold::people((string) $payment->business_id, [(string) $payment->employee_id])->sole();
            $row = StaffPayment::query()->withoutGlobalScope('business')->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $row->isDone() || throw new StaffMoneyException('already_undone', ['number' => Display::digits($row->number)]);
            Posting::reverse(Posting::find((string) $row->business_id, $row) ?? throw new StaffMoneyException('entry_gone'), $reason, userId: $userId);
            $row->forceFill(['state' => StaffPayment::UNDONE, 'undone_by' => $userId, 'undone_at' => now(), 'undone_reason' => $reason])->save();
            $row->setRelation('employee', $employee);
            Audit::record('hr.salary.payment_undone', $row, summary: __('staff_payments.audit.undone', ['number' => $row->number, 'name' => $employee->auditLabel()], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
            DB::afterCommit(fn () => StaffMoneyNotices::payment($row, 'undone', $userId));
            $payment->setRawAttributes($row->getAttributes(), true);

            return $payment;
        });
    }

    /**
     * What was paid of an approved salary sheet: employee id => paisa, only
     * people who got something. Also what was paid on another page (the
     * farm's wages): when the books owe less than the sheet, the rest was paid.
     *
     * Payroll asks this before it undoes a sheet, inside its transaction and
     * with $hold, so that nobody is paid at the same moment.
     *
     * @return array<string, int>
     */
    public static function paidForRun(Business $business, string $runId, bool $hold = false): array
    {
        $id = (string) $business->getKey();
        $net = array_map(intval(...), PayRuns::payable($business, $runId));
        $people = $hold ? StaffHold::people($business, array_keys($net)) : Employee::query()->withoutGlobalScope('business')->where('business_id', $id)->whereKey(array_keys($net))->get()->keyBy(fn (Employee $e) => (string) $e->getKey());
        $owed = StaffBook::owed($id, $people->map(fn (Employee $e) => (string) $e->party_id)->values()->all());
        $out = [];

        foreach (self::parts($id, [$runId])[$runId] ?? [] as $employeeId => $paisa) {
            $out[$employeeId] = $paisa;
        }

        foreach ($people as $employeeId => $employee) {
            $gone = min($net[$employeeId], $net[$employeeId] - ($owed[(string) $employee->party_id] ?? 0));
            $out[$employeeId] = max($out[$employeeId] ?? 0, $gone);
        }

        return array_filter($out, fn (int $v) => $v > 0);
    }

    /**
     * Still open of an approved sheet, never more than is owed: employee id => paisa.
     *
     * @return array<string, int>
     *
     * @throws StaffMoneyException run_gone
     */
    public static function openOfRun(Business $business, string $runId): array
    {
        $net = array_map(intval(...), PayRuns::payable($business, $runId));

        if ($net === []) {
            throw new StaffMoneyException('run_gone', [], 'run');
        }

        $paid = self::paidForRun($business, $runId);

        return array_map(fn (string $e) => max(0, $net[$e] - ($paid[$e] ?? 0)), array_combine(array_keys($net), array_map(strval(...), array_keys($net))));
    }

    /** @param list<string> $runIds @return array<string, array<string, int>> run id => employee id => paisa */
    private static function parts(string $businessId, array $runIds): array
    {
        $out = [];

        foreach (StaffPaymentRun::query()->withoutGlobalScope('business')->where('staff_payment_runs.business_id', $businessId)->whereIn('run_id', $runIds)->join('staff_payments', 'staff_payments.id', '=', 'staff_payment_runs.staff_payment_id')
            ->where('staff_payments.state', StaffPayment::DONE)->groupBy('run_id', 'staff_payment_runs.employee_id')->selectRaw('run_id, staff_payment_runs.employee_id, sum(staff_payment_runs.amount_paisa) as n')->get() as $row) {
            $out[(string) $row->run_id][(string) $row->employee_id] = (int) $row->n;
        }

        return $out;
    }

    /** A payment made from no sheet goes to the oldest ones that are open; the rest is for something else (the farm's wages). @return array<string, int> run id => paisa */
    private static function share(Business $business, Employee $employee, int $amount): array
    {
        $runs = array_filter(PayRuns::lines($business, (string) $employee->getKey()), fn (array $r) => $r['state'] === 'approved' && (int) $r['net_paisa'] > 0);
        usort($runs, fn (array $a, array $b) => [$a['month'], (string) $a['kind']] <=> [$b['month'], (string) $b['kind']]);
        $parts = self::parts((string) $business->getKey(), array_column($runs, 'run_id'));
        $out = [];

        foreach ($runs as $run) {
            $take = min($amount, (int) $run['net_paisa'] - ($parts[$run['run_id']][(string) $employee->getKey()] ?? 0));

            if ($take > 0) {
                $out[(string) $run['run_id']] = $take;
                $amount -= $take;
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $data @param array<string, int> $runs */
    private static function one(Employee $employee, int $amount, array $data, string $userId, array $runs): StaffPayment
    {
        $row = new StaffPayment;
        $row->forceFill([
            'business_id' => $employee->business_id, 'employee_id' => $employee->getKey(), 'party_id' => $employee->party_id, 'number' => StaffHold::nextNumber((string) $employee->business_id, 'staff_payments', (string) StaffMoneySettings::get('payment_prefix')),
            'form_key' => $data['key'], 'amount_paisa' => $amount, 'account_id' => $data['account_id'], 'paid_on' => $data['day'], 'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => $userId,
        ])->save();
        $row->setRelation('employee', $employee);

        foreach ($runs as $runId => $paisa) {
            (new StaffPaymentRun)->forceFill(['business_id' => $row->business_id, 'staff_payment_id' => $row->getKey(), 'employee_id' => $employee->getKey(), 'run_id' => $runId, 'amount_paisa' => $paisa, 'created_at' => now()])->save();
        }

        // Batch 30 (M48.05): out of the fund the form names.
        Funds::posting(Business::query()->findOrFail($row->business_id), 'staff_payment', fn (array $fund) => Posting::post(
            business: (string) $row->business_id, date: $data['day'], dimensions: $fund,
            lines: [['account' => (string) StaffMoneySettings::get('accounts.owed'), 'debit' => $amount, 'party_id' => (string) $row->party_id], ['account' => $data['account_id'], 'credit' => $amount]],
            // No name: the cash book is read by more people than may see salaries.
            source: $row, memo: __('staff_payments.memo', ['number' => $row->number], 'bn'), rule: 'staff_payment.v1', userId: $userId,
        ));
        Audit::record('hr.salary.paid', $row, summary: __('staff_payments.audit.paid', ['number' => $row->number, 'name' => $employee->auditLabel()], 'bn'), business: (string) $row->business_id);
        DB::afterCommit(fn () => StaffMoneyNotices::payment($row, 'paid', $userId));

        return $row;
    }
}
