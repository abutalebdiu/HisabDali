<?php

namespace App\Modules\ChamberIncome\Tests;

use App\Models\BusinessModule;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberFees\Tests\ChamberSetup;
use App\Modules\ChamberIncome\Support\IncomeBook;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M76.03 The day and the month of a chamber against the ledger, and who sees what. Added by hand (batch 44). */
class ChamberIncomeTest extends TestCase
{
    use ChamberSetup;
    use PageWalk;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    private function money(string $type, string $code, int $taka, string $day = '2027-01-12'): void
    {
        CategoryVouchers::record($this->chamber, $type, ['voucher_date' => $day, 'notes' => null, 'party_id' => null, 'operation_id' => null, 'asset_id' => null,
            'lines' => [['account_id' => (string) SystemAccounts::ensure($this->chamber, $code)->getKey(), 'amount_paisa' => $taka * 100, 'description' => null]], 'payments' => [['account_id' => $this->till(), 'amount_paisa' => $taka * 100]]], $this->by());
    }

    /** An assistant with ৳6,000, December written, part of it given. */
    private function assistant(int $given = 4000): MosqueStaff
    {
        $staff = Staff::add($this->chamber, ['name' => 'নমুনা সহকারী', 'post' => 'chamber_assistant', 'from' => '2026-01-01', 'monthly' => 600000, 'rate_from' => '2026-01-01'], $this->by());
        Wages::write($this->chamber, '2026-12', [(string) $staff->getKey() => ['seen' => (int) Wages::reckon($staff->load('rates'), '2026-12')['pay']]], ['day' => '2026-12-31', 'key' => (string) Str::uuid()], $this->by());
        Pays::pay($this->chamber, [(string) $staff->getKey() => $given * 100], ['account_id' => $this->till(), 'day' => '2027-01-12', 'key' => (string) Str::uuid()], $this->by());

        return $staff;
    }

    public function test_the_day_and_the_month_are_those_of_the_ledger(): void
    {
        $this->rate();
        $this->rate('old', 500);
        $this->rate('report', 0);
        $bank = $this->till('1010');
        $this->took($this->serial(), 800);
        $this->took($this->serial(), 800, ['less' => 30000, 'why' => 'poor']);
        $this->took($this->serial('old'), 500, ['account_id' => $bank]);
        $this->took($this->serial('report'), 0);
        // Came as a new one, paid as an old one; and one nobody took a fee from.
        $this->took($this->serial('new'), 500, ['kind' => 'old']);
        $this->serial('new');
        $this->serial('new', 'waiting');
        $this->took($this->serial('new', 'done', '2027-01-11'), 800, ['day' => '2027-01-11']);
        $this->money('expense', '5100', 1000);
        $this->money('expense', '5110', 200, '2027-01-11');
        $this->money('income', '4090', 150);
        $this->assistant();

        [$row] = IncomeBook::days($this->chamber, '2027-01-12', '2027-01-12');
        $this->assertSame(['patients' => 6, 'new' => 3, 'old' => 2, 'report' => 1, 'untaken' => 1, 'free' => 1, 'less' => 30000, 'fees' => 230000, 'income' => 15000, 'costs' => 100000, 'pay' => 400000, 'left' => 230000 + 15000 - 100000 - 400000], array_diff_key(array_replace(['patients' => 0, 'new' => 0, 'old' => 0, 'report' => 0, 'untaken' => 0, 'free' => 0, 'less' => 0, 'fees' => 0, 'income' => 0, 'costs' => 0, 'pay' => 0, 'left' => 0], $row), ['day' => 0]));
        $kinds = IncomeBook::kinds($this->chamber, '2027-01-12', '2027-01-12');
        $this->assertSame([130000, 100000, 0], array_column($kinds, 'fees'));
        $this->assertSame(230000, array_sum(IncomeBook::places($this->chamber, '2027-01-12', '2027-01-12')));

        $month = IncomeBook::days($this->chamber, '2027-01-01', '2027-01-12');
        $total = IncomeBook::total($month);
        $this->assertSame([2, 7, 310000, 120000], [count($month), $total['patients'], $total['fees'], $total['costs']]);
        // The profit of these days, with the pay that was given instead of the one that was written (December: none here).
        $books = -(int) (DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->chamber->getKey())->whereIn('a.account_type', ['income', 'expense'])->whereBetween('l.entry_date', ['2027-01-01', '2027-01-12'])->sum(DB::raw('l.debit - l.credit')));
        $this->assertSame($books - 400000, $total['left']);
        $this->assertSame($total['costs'], array_sum(IncomeBook::costs($this->chamber, '2027-01-01', '2027-01-12')));
        $this->assertSame($total['income'], array_sum(IncomeBook::otherIncome($this->chamber, '2027-01-01', '2027-01-12')));
        $this->assertSame(['today' => 230000, 'month' => 310000], IncomeBook::now($this->chamber));
        // The day the month was only written nothing was given.
        $this->assertSame(0, IncomeBook::total(IncomeBook::days($this->chamber, '2026-12-01', '2026-12-31'))['pay']);

        $page = $this->whole($this->get(route('panel.chamber_income.index')))->assertSee('৳২,৩০০.০০')->assertSee('১ জনের ফি লেখা হয়নি')->assertDontSee('সিরিয়াল ১')->assertDontSee('নমুনা সহকারী');
        $page->assertSee(route('panel.expenses.create', ['category' => $this->till('5100')]))->assertSee(route('panel.cash_counts.create'));
        $this->whole($this->get(route('panel.chamber_income.index', ['period' => 'this_month'])))->assertSee('১১-০১-২০২৭')->assertSee('৳৩,১০০.০০');
        $this->get(route('panel.chamber_income.index', ['period' => 'this_month', 'export' => 'xlsx']))->assertOk();
        $this->get(route('panel.chamber_income.index', ['period' => 'this_month', 'export' => 'pdf']))->assertOk();
    }

    public function test_a_receipt_taken_back_later_leaves_both_days_right(): void
    {
        $this->rate();
        $fee = $this->took($this->serial(), 800);
        Carbon::setTestNow(Carbon::parse('2027-01-13 18:00', 'Asia/Dhaka')->utc());
        VisitFees::undo($fee, 'given_back', $this->by());
        [$first, $second] = [IncomeBook::total(IncomeBook::days($this->chamber, '2027-01-12', '2027-01-12')), IncomeBook::total(IncomeBook::days($this->chamber, '2027-01-13', '2027-01-13'))];
        // The books take it back on its own day, so both days are right.
        $this->assertSame([0, 0, 1, 1], [$first['fees'], $second['fees'], $first['patients'], $first['untaken']]);
        $this->whole($this->get(route('panel.chamber_income.index', ['period' => 'yesterday'])))->assertDontSee('রসিদ বাতিলের কারণে');
        // Where the books had to write it on another day (a closed month), that is said.
        Posting::post($this->chamber, '2027-01-13', ['4998' => 800_00, '1010' => -800_00], ['type' => 'test', 'id' => (string) Str::uuid()], memo: 'test');
        $this->whole($this->get(route('panel.chamber_income.index')))->assertSee('রসিদ বাতিলের কারণে')->assertSee('−৳৮০০.০০');
    }

    public function test_pay_is_only_for_who_may_see_it(): void
    {
        $this->rate();
        $this->took($this->serial(), 800);
        $this->assistant(4321);
        $this->whole($this->get(route('panel.chamber_income.index')))->assertSee('৳৪,৩২১.০০')->assertSee('হাতে থাকল');
        $this->asChamberStaff('data_entry', with: ['health.chamber.income.view', 'core.report.report.export', 'core.ledger.expense.create']);
        foreach (['today', 'this_month'] as $period) {
            $this->whole($this->get(route('panel.chamber_income.index', ['period' => $period])))->assertDontSee('৪,৩২১')->assertDontSee('৳৩,৫২১')->assertSee('সহকারীর বেতন এই হিসাবে নেই');
        }

        $html = (string) $this->get(route('panel.chamber_income.index', ['period' => 'this_month', 'export' => 'pdf']))->getContent();
        $this->assertStringNotContainsString('৪,৩২১', $html);
        $this->asChamberStaff('data_entry', without: ['health.chamber.income.view']);
        $this->get(route('panel.chamber_income.index'))->assertForbidden();
    }

    public function test_the_first_page_of_a_chamber(): void
    {
        $this->rate();
        $this->serial(state: 'waiting');
        $this->took($this->serial(), 800);
        $page = $this->get(route('panel.home'))->assertOk()->assertSee('সিরিয়াল দিন')->assertSee('পরের জন')->assertSee('আজকের চেম্বার')->assertSee('আজ ফি')->assertSee('৳৮০০.০০')->assertSee('চেম্বারের দিন ও সময় লিখুন');
        $page->assertDontSee('নতুন বিক্রি')->assertDontSee('সিরিয়াল ১');
        $this->asChamberStaff('data_entry', without: ['health.chamber.fee.view', 'health.chamber.fee.take']);
        $this->get(route('panel.home'))->assertOk()->assertSee('আজ সিরিয়াল')->assertDontSee('আজ ফি')->assertDontSee('এই মাসে ফি');
    }

    public function test_both_languages_and_while_hr_is_on(): void
    {
        $this->rate();
        $this->took($this->serial(), 800);
        $this->assistant();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->chamber->getKey(), 'module' => 'M79'], ['enabled' => true]);
        ModuleSwitch::flush();
        $this->freshAccess();

        foreach (['bn', 'en'] as $locale) {
            $this->doctor->forceFill(['locale' => $locale])->save();
            app()->setLocale($locale);
            $found = $this->walkPages([route('panel.chamber_income.index'), route('panel.chamber_income.index', ['period' => 'this_month'])], '#^/panel/chamber_income#', $locale, ['পরীক্ষার দোকান', $this->doctor->name], 40);
            $this->assertSame([], $found['faults']);
        }
    }
}
