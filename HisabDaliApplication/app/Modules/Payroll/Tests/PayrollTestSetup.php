<?php

namespace App\Modules\Payroll\Tests;

use App\Models\Business;
use App\Models\JournalLine;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Support\MonthClose;
use App\Modules\Hr\Tests\HrTestSetup;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayStructure;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Modules\Payroll\Support\Structures;

/** M79 Employees with pay and a closed November 2026 (30 days, Fridays 6, 13, 20, 27 off) for the tests. Added by hand (batch 19). */
trait PayrollTestSetup
{
    use HrTestSetup;

    protected const MONTH = '2026-11';

    /** @param array<string, mixed> $terms */
    protected function pay(Employee $employee, array $terms = [], string $from = '2026-01-01'): PayStructure
    {
        return Structures::add($employee->load('business'), $from, $terms + ['kind' => 'monthly', 'basic_paisa' => 1500000, 'allowances' => [], 'pieces' => [], 'over_way' => 'none', 'over_times' => 0, 'over_paisa' => 0, 'commission_from' => 'hand', 'commission_bp' => 0, 'absence_by' => null], null, (string) $employee->business->owner_id);
    }

    /** Marks of November: every working day present but for these. @param array<int, string|null> $marks day => mark, null = not marked */
    protected function november(Employee $employee, array $marks = []): void
    {
        foreach (range(1, 30) as $d) {
            $day = sprintf('2026-11-%02d', $d);
            $mark = array_key_exists($d, $marks) ? $marks[$d] : (in_array($d, [6, 13, 20, 27], true) ? null : 'present');

            if ($mark !== null && $employee->wasThereOn($day)) {
                (new HrAttendance)->forceFill(['business_id' => $employee->business_id, 'employee_id' => $employee->getKey(), 'day' => $day, 'mark' => $mark])->save();
            }
        }
    }

    protected function closeNovember(Business $business): void
    {
        MonthClose::close($business, self::MONTH, true, (string) $business->owner_id);
    }

    /** One employee with 15,000 a month who came every day, November closed, 5 December. @return array{0: User, 1: Business, 2: Employee} */
    protected function ready(): array
    {
        $this->clockAt('2026-12-05 10:00');
        [$owner, $business] = $this->owner();
        $karim = $this->employee($business, 'করিম মিয়া', ['mobile' => '+8801711223344']);
        $this->pay($karim);
        $this->november($karim);
        $this->closeNovember($business);

        return [$owner, $business, $karim];
    }

    /** Draft, looked through and approved by the owner (alone, so he may). */
    protected function approved(Business $business, ?PayRun $run = null): PayRun
    {
        $owner = (string) $business->owner_id;
        $run ??= PayRuns::draft($business, self::MONTH, $owner);
        PayRuns::check($run, $run->version, $owner);

        return PayRuns::approve($run, $run->version, true, $owner);
    }

    /** Another login of the business with these rights only. @param list<string> $keys */
    protected function helperWith(Business $business, array $keys): User
    {
        $n = Role::withoutGlobalScope('business')->where('business_id', $business->getKey())->count();
        $role = new Role(['name_bn' => 'হিসাব সহকারী '.$n, 'name_en' => 'Pay clerk '.$n]);
        $role->forceFill(['business_id' => $business->getKey()])->save();
        $role->syncPermissions(['core.business.profile.view', ...$keys]);
        $user = User::factory()->create();
        (new Membership(['name' => $user->name, 'mobile' => $user->mobile, 'role_id' => $role->getKey()]))->forceFill(['business_id' => $business->getKey(), 'user_id' => $user->getKey(), 'status' => Membership::ACTIVE, 'joined_at' => now()])->save();
        $this->asMember($user, $business);

        return $user;
    }

    /** @param array<string, mixed> $values */
    protected function payRules(Business $business, array $values): void
    {
        PayrollSettings::save($business, $values);
    }

    /** Debit less credit of an account in the books, of one party or of all. */
    protected function book(Business $business, string $code, ?Employee $employee = null): int
    {
        $sum = JournalLine::withoutGlobalScope('business')->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')->where('ledger_lines.business_id', $business->getKey())->where('accounts.code', $code)
            ->when($employee, fn ($q) => $q->where('ledger_lines.party_id', $employee->party_id))->selectRaw('coalesce(sum(ledger_lines.debit), 0) as d, coalesce(sum(ledger_lines.credit), 0) as c')->first();

        return (int) $sum->d - (int) $sum->c;
    }

    /** No key of a language file left on the page. */
    protected function noRawWords(string $html): void
    {
        $text = strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html));
        $this->assertSame(0, preg_match('/\b(payroll|pay_items|hr|hr_attendance|staff_money|ui|sms)\.[a-z_]+(\.[a-z_]+)*/', $text, $m), $m[0] ?? '');
    }
}
