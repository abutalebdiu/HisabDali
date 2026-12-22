<?php

namespace App\Modules\StaffMoney\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Tests\HrTestSetup;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\StaffMoney\Support\StaffBook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M79.06, M79.09 Accounts, salary that is owed, and the check that an employee's figures are the ledger's. Added by hand (batch 19). */
trait StaffMoneyTestSetup
{
    use HrTestSetup;

    protected function account(Business $business, string $code): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->id)->where('code', $code)->value('id');
    }

    /** Debit less credit on an account, of one party when given. */
    protected function net(Business $business, string $code, ?Employee $employee = null): int
    {
        return (int) DB::table('ledger_lines')->where('business_id', $business->id)->where('account_id', $this->account($business, $code))->when($employee, fn ($q) => $q->where('party_id', $employee->party_id))->selectRaw('coalesce(sum(debit) - sum(credit), 0) as n')->value('n');
    }

    /** An approved salary sheet as payroll leaves it: its rows, and Dr 5140 / Cr 2020. @param list<array{0: Employee, 1: int}> $people paisa */
    protected function salary(Business $business, string $month, array $people, string $day = '2026-12-20'): PayRun
    {
        $run = new PayRun;
        $run->forceFill(['business_id' => $business->id, 'kind' => 'salary', 'month' => $month, 'state' => PayRun::APPROVED, 'approved_at' => now(), 'people' => count($people), 'entry_date' => $day, 'entries' => 1])->save();
        $lines = [];

        foreach ($people as [$employee, $paisa]) {
            (new PayLine)->forceFill(['business_id' => $business->id, 'pay_run_id' => $run->id, 'employee_id' => $employee->id, 'party_id' => $employee->party_id, 'name' => $employee->displayName(), 'number' => $employee->number, 'gross_paisa' => $paisa, 'net_paisa' => $paisa])->save();
            $lines[] = ['account' => '5140', 'debit' => $paisa, 'party_id' => (string) $employee->party_id];
            $lines[] = ['account' => '2020', 'credit' => $paisa, 'party_id' => (string) $employee->party_id];
        }

        Posting::post($business, $day, $lines, $run, memo: 'বেতন', event: 'approved_1', rule: 'payroll.v1');

        return $run;
    }

    /** What the pages say is what the books say, to the paisa. */
    protected function assertBooks(Business $business, Employee $employee, int $owed, int $out): void
    {
        $this->assertSame([$owed, $out], [StaffBook::owedTo($employee), StaffBook::outOf($employee)]);
        $this->assertSame([-$owed, $out], [$this->net($business, '2020', $employee), $this->net($business, '1110', $employee)]);
        $this->assertSame(0, Advances::loose($employee));
        $book = StaffBook::statement($employee, '2026-01-01', '2026-12-31');
        $this->assertSame([$owed, $out], [$book['closing']['owed'], $book['closing']['out']]);
        $this->assertSame([$owed, $out], [$book['sums']['earned'] - $book['sums']['paid'], $book['sums']['given'] - $book['sums']['back']]);
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('business_id', $business->id)->selectRaw('sum(debit) - sum(credit) as n')->value('n'));
    }

    /** @param array<string, mixed> $data */
    protected function giving(Business $business, Employee $employee, string $amount, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('panel.staff_advances.create'))->post(route('panel.staff_advances.store'), $data + ['employee_id' => $employee->id, 'amount' => $amount, 'months' => 1, 'first_month' => '2026-12', 'account_id' => $this->account($business, '1010'), 'day' => '2026-12-22', 'key' => (string) Str::uuid7()]);
    }

    /** @param array<string, string> $amounts employee id => taka @param array<string, mixed> $data */
    protected function paying(Business $business, array $amounts, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('panel.staff_payments.create'))->post(route('panel.staff_payments.store'), $data + ['people' => array_keys($amounts), 'amounts' => $amounts, 'account_id' => $this->account($business, '1010'), 'day' => '2026-12-22', 'key' => (string) Str::uuid7()]);
    }
}
