<?php

namespace App\Modules\DiagIncome\Tests;

use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagBills\Tests\DiagSetup;
use App\Modules\DiagIncome\Support\IncomeBook;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M77.02 The day and the month of a centre against the ledger, who sees what, the first page. Added by hand (batch 45). */
class DiagIncomeTest extends TestCase
{
    use DiagSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    private function money(string $type, string $code, int $taka, string $day): void
    {
        CategoryVouchers::record($this->centre, $type, ['voucher_date' => $day, 'notes' => null, 'party_id' => null, 'operation_id' => null, 'asset_id' => null,
            'lines' => [['account_id' => (string) SystemAccounts::ensure($this->centre, $code)->getKey(), 'amount_paisa' => $taka * 100, 'description' => null]], 'payments' => [['account_id' => $this->till(), 'amount_paisa' => $taka * 100]]], $this->by());
    }

    /** Income without costs of all the books, in paisa. */
    private function profit(string $from, string $until): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->centre->getKey())->whereIn('a.account_type', ['income', 'expense'])->whereBetween('l.entry_date', [$from, $until])->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n');
    }

    /** Two days of bills, a month of costs; reagents, a doctor and pay as other parts write them. */
    private function days(): void
    {
        [$a, $b] = [$this->diagTest('A', 400), $this->diagTest('B', 600)];
        $old = $this->bill([$a, $b], ['paid' => 30000, 'account_id' => $this->till(), 'day' => '2027-01-18']);
        $this->bill([$a, $b], ['whole' => true, 'less' => 10000, 'less_why' => 'poor', 'account_id' => $this->till('1010')]);
        Bills::take($old, ['paisa' => 50000, 'account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $dropped = $this->bill([$a, $b], ['whole' => true, 'account_id' => $this->till()]);
        Bills::drop($dropped->lines()->get()->last(), ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $gone = $this->bill([$b]);
        Bills::cancel($gone, ['why' => 'twice', 'form_key' => $this->key()], $this->by());
        $this->money('expense', '5290', 150, '2027-01-20');
        $this->money('expense', '5100', 1000, '2027-01-02');
        $this->money('income', '4090', 70, '2027-01-20');

        foreach (['5949' => 45, '5948' => 80, '5140' => 500] as $code => $taka) {
            SystemAccounts::ensure($this->centre, (string) $code);
            Posting::post($this->centre, '2027-01-20', [(string) $code => $taka * 100, '1010' => -$taka * 100], ['type' => 'test', 'id' => $this->key()], memo: 'test');
        }
    }

    public function test_the_day_and_the_month_are_those_of_the_ledger(): void
    {
        $this->days();
        $rows = IncomeBook::days($this->centre, '2027-01-01', '2027-01-31');
        $this->assertSame(['2027-01-02', '2027-01-18', '2027-01-20'], array_column($rows, 'day'));
        $taka = fn (array $r, array $keys) => array_map(fn (string $k) => in_array($k, ['bills', 'tests'], true) ? $r[$k] : $r[$k] / 100, $keys);
        $this->assertEquals([1, 2, 1000, 0, 200, 300, 0, 0, 300], $taka($rows[1], ['bills', 'tests', 'gross', 'less', 'owed', 'same', 'older', 'back', 'taken']));
        // 900 + 1,000 of today, 500 of the older bill, 600 given back.
        $this->assertEquals([2, 3, 1400, 100, 0, 1900, 500, 600, 1800, 70, 45, 80, 500, 150, 1095], $taka($rows[2], ['bills', 'tests', 'gross', 'less', 'owed', 'same', 'older', 'back', 'taken', 'income', 'reagents', 'referrers', 'pay', 'costs', 'left']));

        foreach ([['2027-01-20', '2027-01-20'], ['2027-01-01', '2027-01-31'], ['2027-01-18', '2027-01-19']] as [$from, $until]) {
            $total = IncomeBook::total(IncomeBook::days($this->centre, $from, $until));
            $this->assertSame($this->profit($from, $until), $total['left']);
            $this->assertSame($total['taken'], array_sum(IncomeBook::places($this->centre, $from, $until)));
            $this->assertSame([$total['income'], $total['costs']], [array_sum(IncomeBook::otherIncome($this->centre, $from, $until)), array_sum(IncomeBook::costs($this->centre, $from, $until))]);
            $this->assertSame($total['gross'] - $total['less'], array_sum(array_column(IncomeBook::byTest($this->centre, $from, $until), 'paisa')));
        }

        $page = $this->whole($this->get(route('panel.diag_income.index')))->assertSee('৳১,৮০০.০০')->assertSee('৳১,০৯৫.০০')->assertDontSee('বিল ১');
        $this->assertStringContainsString(route('panel.expenses.create'), (string) $page->getContent());
        $this->whole($this->withSession(['locale' => 'en'])->get(route('panel.diag_income.index', ['period' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-20'])))->assertSee('Money that came in');
        $this->get(route('panel.diag_income.index', ['period' => 'custom', 'from' => '2027-01-01', 'to' => '2027-01-20', 'export' => 'xlsx']))->assertOk();
    }

    public function test_pay_and_money_of_doctors_have_their_own_keys(): void
    {
        $this->days();
        $this->asCentreStaff('data_entry', without: ['hr.salary.view', 'health.diagnostic.referrer.view'], with: ['health.diagnostic.income.view']);
        $this->whole($this->get(route('panel.diag_income.index')))->assertSee(__('diag_income.not_all'))->assertDontSee('৳১,০৯৫.০০')->assertDontSee('৳৫০০.০০</span></li>'."\n".'                    <li', false)->assertDontSee(__('diag_income.columns.referrers'))->assertDontSee(__('diag_income.columns.left'));
        $this->asCentreStaff('viewer');
        $this->get(route('panel.diag_income.index'))->assertForbidden();
    }

    public function test_the_first_page_of_a_centre(): void
    {
        $home = $this->whole($this->get(route('panel.home')))->assertSee(__('panel.dashboard.first.diag_tests'))->assertDontSee(__('panel.dashboard.q_sale'))->assertDontSee('বিক্রি ও খরচ');
        $home->assertSee(route('panel.diag_bills.create'), false)->assertSee(route('panel.diag_income.index'), false);
        $this->days();
        $this->whole($this->get(route('panel.home')))->assertSee(__('diag_income.card.waiting'))->assertSee('৳১,৮০০.০০')->assertSee('৳২০০.০০');
        Carbon::setTestNow();
    }
}
