<?php

namespace App\Modules\StaffFunds\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\Bonuses;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\Payroll\Support\Payslips;
use App\Modules\StaffFunds\Models\SalaryTaxYear;
use App\Modules\StaffFunds\Models\StaffPfRow;
use App\Modules\StaffFunds\Models\StaffTaxRow;
use App\Modules\StaffFunds\Support\PfBook;
use App\Modules\StaffFunds\Support\SalaryTax;
use App\Modules\StaffFunds\Support\TaxYears;
use App\Modules\StaffMoney\Support\StaffBook;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M79.10 Tax and provident fund kept back in a salary sheet, in the books and back. Added by hand (batch 26). */
class KeptFromSalaryTest extends TestCase
{
    use RefreshDatabase, StaffFundsTestSetup;

    /** November to June, 8 × 100,000: a third off, 133,333.33 over the free sum, 13,333.33 of tax in 8 parts. */
    private const TAX = 166667;

    public function test_tax_and_fund_are_part_of_the_cost_and_not_a_cut(): void
    {
        [, $business, $karim] = $this->wellPaid();
        $this->switchOn($business, 'tax');
        $this->switchOn($business, 'pf', ['pf_own_bp' => 750, 'pf_business_bp' => 700]);
        $this->card($karim);
        PfBook::join($karim, '2026-01-01', (string) $business->owner_id);
        $this->post(route('panel.payroll.store'), ['month' => self::MONTH])->assertSessionHasNoErrors();
        $run = PayRun::query()->sole();
        $line = $run->lines()->sole();
        // 7.5% and 7% of the basic of 60,000.
        $kept = self::TAX + 450000;
        $this->assertSame([10000000, 0, $kept, 0, 10000000 - $kept], [$line->gross_paisa, $line->cut_paisa, $line->kept_paisa, $line->advance_paisa, $line->net_paisa]);
        $this->assertSame([$kept, 10000000 - $kept], [$run->kept_paisa, $run->net_paisa]);
        $this->get(route('panel.payroll.show', $run))->assertOk()->assertSee('কর ও তহবিল')->assertSee('৳৬,১৬৬.৬৭');
        $page = $this->get(route('panel.payroll.line', [$run, $line]))->assertOk()->assertSee('আয়কর (কেটে রাখা)')->assertSee('করের হিসাব ধাপে ধাপে')->assertSee('৳১৩,৩৩৩.৩৩')->assertSee('এই করের হার এখনো');
        $this->noKeys((string) $page->getContent());

        $run = $this->approved($business, $run);
        $this->assertSame([10000000, 420000], [$this->book($business, '5140', $karim), $this->book($business, '5986')]);
        $this->assertSame([-(10000000 - $kept), -self::TAX, -870000], [$this->book($business, '2020', $karim), $this->book($business, '2170'), $this->book($business, '2175', $karim)]);
        $this->assertFund($business, $karim, 450000, 420000);
        $this->assertSame(self::TAX, SalaryTax::kept($karim, '2026-27'));
        $row = StaffTaxRow::query()->sole();
        $this->assertSame([80000000, 1333333, 8], [json_decode($row->sums, true)['income'], json_decode($row->sums, true)['tax'], json_decode($row->sums, true)['months']]);
        $this->assertStringNotContainsString('general', (string) DB::table('staff_tax_rows')->value('sums_enc'));
        $this->assertNotNull(TaxYears::current('2026-27')->used_at);

        // The slip, the paper, the file, the statement.
        $slip = Payslips::data($run->lines()->with('run.bonus')->sole(), 'en');
        $this->assertSame(['Income tax (kept back)', 'Provident fund (your part)'], array_column($slip['cuts'], 'name'));
        $this->assertStringContainsString('4,200', $slip['fund']);
        $this->get(route('panel.payroll.slip', [$run, $line]))->assertOk()->assertSee('ভবিষ্য তহবিলে আরও');
        $this->get(route('panel.payroll.show', [$run, 'print' => 1]))->assertOk()->assertSee('কর ও তহবিল');
        $this->assertStringContainsString('6166.67', $this->get(route('panel.payroll.csv', $run))->streamedContent());
        $this->get(route('panel.payroll.line', [$run, $line]))->assertOk()->assertSee('৳১৩,৩৩৩.৩৩');
        $this->assertSame(10000000 - $kept, StaffBook::owedTo($karim));
        $this->get(route('panel.staff_book.show', $karim))->assertOk()->assertSee('কর ও ভবিষ্য তহবিল');

        // Taken back: nothing is left anywhere.
        $this->post(route('panel.payroll.reverse', $run), ['reason' => 'হাজিরা ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
        foreach (['5140', '5986', '2020', '2170', '2175'] as $code) {
            $this->assertSame(0, $this->book($business, $code), $code);
        }
        $this->assertFund($business, $karim, 0, 0);
        $this->assertSame(0, SalaryTax::kept($karim, '2026-27'));

        // And again.
        $this->approved($business);
        $this->assertSame([-self::TAX, 2], [$this->book($business, '2170'), StaffTaxRow::query()->count()]);

        foreach (AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'hr.%')->get() as $log) {
            $this->assertDoesNotMatchRegularExpression('/166667|1666\.67|450000|general/', json_encode([$log->summary, $log->changes, $log->meta], JSON_UNESCAPED_UNICODE), $log->event);
        }
    }

    public function test_nothing_is_kept_while_the_parts_are_off_or_for_people_without_a_card(): void
    {
        [, $business, $karim] = $this->wellPaid();
        $this->card($karim);
        PfBook::join($karim, '2026-01-01', (string) $business->owner_id);
        $run = PayRuns::draft($business, self::MONTH, (string) $business->owner_id);
        $this->assertSame([0, 10000000], [$run->kept_paisa, $run->net_paisa]);
        $this->assertArrayNotHasKey('funds', $run->lines()->sole()->facts);

        // Switched on while the sheet is looked at: it has to be worked out again.
        PayRuns::check($run, $run->version, (string) $business->owner_id);
        $this->switchOn($business, 'tax');
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasErrors('run');
        $this->card($karim, ['is_on' => false]);
        PayRuns::work($run);
        $this->assertSame(0, $run->fresh()->kept_paisa);
    }

    public function test_what_was_told_and_earned_elsewhere_counts(): void
    {
        [, $business, $karim] = $this->wellPaid();
        $this->switchOn($business, 'tax');
        // July to October elsewhere: 400,000 with 10,000 of tax. 1,200,000 in all: 45,000 less 10% of 100,000.
        $this->card($karim, ['before_income_paisa' => 40000000, 'before_tax_paisa' => 1000000, 'investment_paisa' => 10000000]);
        $run = PayRuns::draft($business, self::MONTH, (string) $business->owner_id);
        $this->assertSame((int) round(2500000 / 8), $run->kept_paisa);
        // Told for another year it counts as nothing.
        $this->card($karim, ['before_income_paisa' => 40000000, 'before_tax_paisa' => 1000000, 'told_year' => '2025-26']);
        $this->assertSame(self::TAX, PayRuns::work($run)->kept_paisa);
        // A bonus already planned for later: 100,000 more, two thirds of it over the free sum.
        Bonuses::add($business, ['kind' => 'festival', 'name' => 'ঈদ বোনাস', 'day' => '2027-03-10', 'pay_with' => 'own', 'month' => '2027-03', 'way' => 'percent_gross', 'value' => 10000, 'for_all' => true, 'employee_ids' => [], 'min_months' => 0, 'shorter' => 'none', 'max_absent' => 0, 'max_late' => 0], (string) $business->owner_id);
        $this->assertSame((int) round(2000000 / 8), PayRuns::work($run)->kept_paisa);
    }

    public function test_without_rates_no_tax_is_kept_and_somebody_has_to_look(): void
    {
        [, $business, $karim] = $this->wellPaid();
        SalaryTaxYear::query()->delete();
        $this->switchOn($business, 'tax');
        $this->card($karim);
        $run = PayRuns::draft($business, self::MONTH, (string) $business->owner_id);
        $this->assertSame(0, $run->kept_paisa);
        $this->assertTrue($run->lines()->sole()->warns('tax_no_year'));
        PayRuns::check($run, $run->version, (string) $business->owner_id);
        $this->post(route('panel.payroll.approve', $run), ['version' => $run->version])->assertSessionHasErrors('looked');
        $this->get(route('panel.staff_funds.tax.index'))->assertOk()->assertSee('করের হার এখনো দেওয়া নেই');
    }

    public function test_the_tax_by_hand_needs_a_reason_and_evens_out_later(): void
    {
        [, $business, $karim] = $this->wellPaid();
        $this->switchOn($business, 'tax');
        $this->card($karim);
        $run = PayRuns::draft($business, self::MONTH, (string) $business->owner_id);
        $line = $run->lines()->sole();
        $url = route('panel.staff_funds.tax.month', [$run, $line]);
        $this->put($url, ['tax' => '৫০০'])->assertSessionHasErrors('tax_reason');
        $this->put($url, ['tax' => '৫০০', 'tax_reason' => 'হিসাবরক্ষক বলেছেন'])->assertSessionHasNoErrors();
        $this->assertSame([50000, 9950000], [$line->fresh()->kept_paisa, $line->fresh()->net_paisa]);
        $this->get(route('panel.payroll.line', [$run, $line]))->assertOk()->assertSee('হিসাবরক্ষক বলেছেন');
        // Another change of the line leaves it; "again" takes it away.
        $this->post(route('panel.payroll.change', [$run, $line]), ['kind' => 'plus', 'amount' => '1000', 'reason' => 'যাতায়াত'])->assertSessionHasNoErrors();
        $this->assertSame(50000, $line->fresh()->kept_paisa);
        $run = $this->approved($business, $run->fresh());
        $next = SalaryTax::plan($business, '2026-12', new Collection([$karim]));
        $sums = SalaryTax::sums($next['rules'], $next['people'][(string) $karim->id], 10000000);
        $this->assertSame([10100000, 50000, 7], [$sums['given'], $sums['kept'], $sums['months']]);
        $this->assertSame((int) round(($sums['tax'] - 50000) / 7), $sums['month']);
        $this->put($url, ['again' => 1])->assertSessionHasErrors('run');
        $this->assertSame(50000, $line->fresh()->kept_paisa);

        PayRuns::reverse($run, 'হাজিরা ভুল লেখা হয়েছিল', (string) $business->owner_id);
        $again = PayRuns::draft($business, self::MONTH, (string) $business->owner_id);
        $this->assertSame(50000, $again->kept_paisa);
        $this->put(route('panel.staff_funds.tax.month', [$again, $again->lines()->sole()]), ['again' => 1])->assertSessionHasNoErrors();
        $this->assertGreaterThan(self::TAX, $again->fresh()->kept_paisa);
    }

    public function test_the_fund_starts_after_a_year_and_gives_way_when_the_pay_is_small(): void
    {
        [, $business, $karim] = $this->wellPaid();
        $this->switchOn($business, 'pf');
        $new = $this->employee($business, 'নতুন লোক', ['joined_on' => '2026-01-01']);
        $this->pay($new);
        PfBook::join($karim, '2026-12-01', (string) $business->owner_id);
        PfBook::join($new, '2026-01-01', (string) $business->owner_id);
        $run = PayRuns::draft($business, self::MONTH, (string) $business->owner_id);
        // One is here for eleven months, the other joined the fund after the month.
        $this->assertSame(0, $run->kept_paisa);
        $this->switchOn($business, 'pf', ['pf_min_months' => 11]);
        PayRuns::work($run);
        $line = PayLine::query()->where('employee_id', $new->id)->sole();
        $this->assertSame([105000, 105000], [$line->kept_paisa, $line->facts['funds']['pf_business']]);
        // Only 500 taka of the pay is left: both parts shrink alike.
        PayRuns::change($run, $line, 'minus', 1450000, 'আগের পাওনা', (string) $business->owner_id);
        $line->refresh();
        $this->assertSame([50000, 0, 50000], [$line->kept_paisa, $line->net_paisa, $line->facts['funds']['pf_business']]);
        $this->assertTrue($line->warns('kept_short'));
        $this->approved($business, $run->fresh());
        $this->assertFund($business, $new, 50000, 50000);
        $this->assertSame(50000, $this->book($business, '5140', $new));
        $this->assertSame(1, StaffPfRow::query()->count());
        $this->assertSame(0, Voucher::query()->count());
    }

    public function test_the_migration_goes_back_with_rows_in_place(): void
    {
        [, $business, $karim] = $this->wellPaid();
        $this->switchOn($business, 'tax');
        $this->card($karim);
        $run = $this->approved($business);
        $migration = require base_path('app/Modules/StaffFunds/Database/Migrations/2026_12_31_105100_add_kept_to_pay_runs.php');
        $migration->down();
        // The older rule: net = gross - cut - advance, with the tax among the cuts.
        $row = DB::table('pay_lines')->where('pay_run_id', $run->id)->first();
        $this->assertSame([self::TAX, 10000000 - self::TAX, false], [(int) $row->cut_paisa, (int) $row->net_paisa, property_exists($row, 'kept_paisa')]);
        $migration->up();
        $this->assertSame(0, (int) DB::table('pay_lines')->where('pay_run_id', $run->id)->value('kept_paisa'));
    }
}
