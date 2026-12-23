<?php

namespace App\Modules\StaffFunds\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Payroll\Tests\PayrollTestSetup;
use App\Modules\StaffFunds\Database\Seeders\SalaryTaxYearSeeder;
use App\Modules\StaffFunds\Models\StaffPfRow;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\PfBook;
use App\Modules\StaffFunds\Support\TaxCards;
use Illuminate\Support\Str;

/** M79.10 A business with a closed November 2026, the seeded tax years, and the funds switched on for the tests. Added by hand (batch 26). */
trait StaffFundsTestSetup
{
    use PayrollTestSetup;

    /** Rows of the ledger and the register of one member say the same, and all of them together. */
    protected function assertFund(Business $business, Employee $employee, int $own, int $theirs): void
    {
        $this->assertSame(['own' => $own, 'business' => $theirs], PfBook::balance($employee, StaffPfRow::BOOKS));
        $this->assertSame($own + $theirs, -$this->book($business, '2175', $employee));
        $register = PfBook::register($business);
        $this->assertSame($register['ledger'], $register['sums']['held']);
        $this->assertSame($register['ledger'], -$this->book($business, '2175'));
    }

    /** 100,000 a month, came every day; 5 December. @return array{0: User, 1: Business, 2: Employee} */
    protected function wellPaid(): array
    {
        $this->seed(SalaryTaxYearSeeder::class);
        $this->clockAt('2026-12-05 10:00');
        [$owner, $business] = $this->owner();
        $karim = $this->employee($business, 'করিম মিয়া', ['joined_on' => '2025-01-01']);
        $this->pay($karim, ['basic_paisa' => 6000000, 'allowances' => [['key' => 'house', 'name' => null, 'way' => 'taka', 'value' => 4000000]]], '2025-01-01');
        $this->november($karim);
        $this->closeNovember($business);

        return [$owner, $business, $karim];
    }

    /** @param array<string, mixed> $values */
    protected function switchOn(Business $business, string $part, array $values = []): void
    {
        FundSettings::save($business, $part, $values + [$part.'_on' => 1, $part.'_by' => 'রফিক আহমেদ', $part.'_day' => '2026-12-01']);
    }

    /** @param array<string, mixed> $data */
    protected function card(Employee $employee, array $data = []): void
    {
        TaxCards::save($employee, $data + ['is_on' => true, 'category' => 'general', 'dependants' => '0', 'told_year' => '2026-27', 'investment_paisa' => 0, 'before_income_paisa' => 0, 'before_tax_paisa' => 0], (string) $employee->business->owner_id);
    }

    protected function cash(Business $business): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->id)->where('code', '1010')->value('id');
    }

    protected function key(): string
    {
        return (string) Str::uuid7();
    }

    /** No key of a language file left on the page. */
    protected function noKeys(string $html): void
    {
        $text = strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html));
        $this->assertSame(0, preg_match('/\b(staff_funds|salary_tax|salary_tax_years|payroll|hr|hr_attendance|staff_money|ui|vouchers)\.[a-z_]+(\.[a-z_]+)*/', $text, $m), $m[0] ?? '');
    }
}
