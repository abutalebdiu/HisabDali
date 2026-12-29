<?php

namespace App\Modules\SchoolCosts\Tests;

use App\Models\Voucher;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundMoves;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Support\PayException;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Modules\SchoolCosts\Support\SchoolAccounts;
use App\Modules\SchoolGifts\Support\GiftFigures;
use App\Modules\SchoolGifts\Support\GiftReport;
use App\Modules\SchoolGifts\Tests\SchoolSetup;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.04, M73.05 Money review of batch 43: pay out of a fund in the accounts by fund, a fund put right on the common page, and a long row of steps. Added by hand (batch 43). */
class SchoolMoneyReviewTest extends TestCase
{
    use RefreshDatabase;
    use SchoolSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchool();
    }

    private function cook(int $taka = 6000): MosqueStaff
    {
        $staff = Staff::add($this->school, ['name' => 'রহিম মিয়া', 'post' => 'cook', 'from' => '2025-01-01', 'monthly' => $taka * 100, 'rate_from' => '2025-01-01'], $this->by);
        Wages::write($this->school, '2026-11', [(string) $staff->getKey() => ['seen' => $taka * 100]], ['day' => '2026-12-01', 'key' => (string) Str::uuid()], $this->by);

        return $staff;
    }

    private function give(MosqueStaff $staff, int $taka, ?Fund $fund, string $day = '2026-12-27'): void
    {
        Pays::pay($this->school, [(string) $staff->getKey() => $taka * 100], ['account_id' => $this->cash, 'day' => $day, 'key' => (string) Str::uuid(), 'fund_id' => $fund === null ? null : (string) $fund->getKey()], $this->by);
    }

    /** @return array<string, int> */
    private function row(?Fund $fund, string $from = '2026-12-01', string $until = '2026-12-31'): array
    {
        return array_column(SchoolAccounts::rows($this->school, $from, $until, 'fund'), null, 'key')[(string) $fund?->getKey()] ?? [];
    }

    public function test_pay_out_of_a_fund_is_a_cost_of_that_fund_in_the_accounts_too(): void
    {
        $lillah = $this->fund();
        $this->gift(10000, ['fund_id' => (string) $lillah->getKey()]);
        $this->cost('food', 1000, ['fund_id' => (string) $lillah->getKey()]);
        $cook = $this->cook();
        $this->give($cook, 4000, $lillah);
        $this->give($cook, 500, null);
        $page = SchoolAccounts::fund($this->school, (string) $lillah->getKey(), '2026-12-01', '2026-12-31');
        $this->assertSame([4000_00, 5000_00], [$page['pay'], $page['left']]);
        $this->assertSame([4000_00, 5000_00], [$this->row($lillah)['pay'], $this->row($lillah)['left']], 'the same on both pages');
        $this->assertSame([2000_00, -2000_00], [$this->row(null)['pay'], $this->row(null)['left']]);
        $this->assertSame(6000_00, CostFigures::pay($this->school, '2026-12-01', '2026-12-31'));
        // Taken back: the general money bears it again.
        Vouchers::reverse(Voucher::query()->where('voucher_type', 'school_wage_pay')->where('total_paisa', 4000_00)->sole(), 'ভুল লেখা হয়েছে', $this->by);
        $this->assertSame([0, 6000_00], [$this->row($lillah)['pay'], $this->row(null)['pay']]);
        $this->complete($this->get(route('panel.school_costs.report', ['by' => 'fund'])));
    }

    public function test_headings_of_fees_and_gifts_are_not_written_on_the_common_income_form(): void
    {
        $this->gift(100);
        $this->gift(100, ['kind' => 'zakat', 'zakat_yes' => true]);
        \App\Modules\Ledger\Support\SystemAccounts::ensure($this->school, '4995');
        $codes = DB::table('accounts')->whereIn('id', array_keys(CategoryVouchers::categoryOptions('income')))->pluck('code')->all();
        $this->assertSame([], array_values(array_intersect($codes, ['4971', '4974', '4983', '4995', '4977', '4996', '4997'])));
    }

    public function test_funds_reports_and_books_say_the_same_after_any_row_of_steps(): void
    {
        mt_srand(3);
        $funds = [null, $this->fund(), $this->fund(Fund::ORPHAN), $this->fund(Fund::OTHER, 'পাঠাগার')];
        $cook = $this->cook(9000);
        $done = [];
        $id = (string) $this->school->getKey();

        foreach (range(1, 45) as $i) {
            $fund = $funds[mt_rand(0, 3)];
            $fundId = $fund === null ? null : (string) $fund->getKey();
            $day = '2026-1'.mt_rand(1, 2).'-'.mt_rand(10, 28);
            $what = ['gift', 'gift', 'cost', 'cost', 'cost', 'owed', 'back', 'back', 'right', 'pay', 'move'][mt_rand(0, 10)];

            try {
                match ($what) {
                    'gift' => $this->gift(mt_rand(1, 3000), ['fund_id' => $fundId ?? '', 'day' => $day, 'kind' => ['gift', 'grant'][$g = mt_rand(0, 1)]] + ($g === 1 ? ['who' => 'new', 'name' => 'নমুনা দাতা '.$i] : [])),
                    'cost' => $this->cost(['food', 'rent', 'event'][mt_rand(0, 2)], mt_rand(1, 2500), ['fund_id' => $fundId, 'day' => $day]),
                    'owed' => $this->cost('food', mt_rand(1, 2500), ['fund_id' => $fundId, 'day' => $day, 'pay' => 'owed', 'who' => 'নমুনা দোকান '.$i]),
                    'back' => Vouchers::reverse(Voucher::query()->where('status', 'posted')->whereIn('voucher_type', ['school_gift', 'expense', 'school_wage_pay', 'fund_move'])->orderBy('created_at')->orderBy('id')->skip(mt_rand(0, 12))->firstOrFail(), 'ভুল লেখা হয়েছে', $this->by),
                    'right' => $this->putRight(mt_rand(1, 3000)),
                    'pay' => $this->give($cook, mt_rand(1, 1500), $fund, '2026-12-'.mt_rand(10, 28)),
                    'move' => FundMoves::move($this->school, null, (string) $funds[mt_rand(1, 3)]->getKey(), mt_rand(1, 1000) * 100, $day, 'শুরুর টাকা', $this->by),
                };
                $done[$what] = ($done[$what] ?? 0) + 1;
            } catch (VoucherException|PayException|\Illuminate\Database\Eloquent\ModelNotFoundException) {
                // Refused: nothing may have changed.
            }

            $has = Funds::moneys($id);
            $this->assertGreaterThanOrEqual(0, min([0, ...array_diff_key($has, ['' => 0])]), $i.' '.$what);
            $cash = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $id)->where('a.is_payment_account', true)->sum(DB::raw('l.debit - l.credit'));
            $this->assertSame($cash, array_sum($has), $i.' '.$what);

            foreach ([['2026-11-01', '2026-11-30'], ['2026-01-01', '2026-12-31']] as [$from, $to]) {
                $sum = fn (string $by) => array_map(fn (string $k) => (int) array_sum(array_column(SchoolAccounts::rows($this->school, $from, $to, $by), $k)), ['gifts', 'costs', 'pay', 'left']);
                $gifts = GiftFigures::between($this->school, $from, $to);
                $costs = CostFigures::between($this->school, $from, $to);
                $pay = CostFigures::pay($this->school, $from, $to);
                $this->assertSame([$gifts, $costs, $pay, $gifts - $costs - $pay], $sum('month'), $i.' '.$what);
                $this->assertSame($sum('month'), $sum('fund'), $i.' '.$what);

                foreach (GiftReport::BY as $by) {
                    $this->assertSame($gifts, GiftReport::table($this->school, $from, $to, $by)['total'], $i.' '.$by);
                }

                $this->assertSame($gifts, (int) array_sum(array_column(GiftReport::donors($this->school, $from, $to), 'total')), $i.' '.$what);
            }

            foreach (array_filter($funds) as $f) {
                $page = SchoolAccounts::fund($this->school, (string) $f->getKey(), '2026-01-01', '2026-12-31');
                $this->assertSame($has[(string) $f->getKey()] ?? 0, $page['left'], $i.' '.$what);
                $this->assertSame($page['left'], $page['given'] + $page['came_other'] + $page['moved'] - $page['food'] - $page['pay'] - $page['other'], $i.' '.$what);
            }
        }

        $this->assertCount(7, $done, implode(' ', array_keys($done)));
    }

    /** A cost put right on the common page of vouchers: another sum. */
    private function putRight(int $taka): void
    {
        $old = Voucher::query()->where('status', 'posted')->where('voucher_type', 'expense')->where('due_paisa', 0)->with('lines')->orderByDesc('created_at')->firstOrFail();
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => $old->voucher_date->toDateString(), 'party_id' => $old->party_id,
            'lines' => [['account_id' => (string) $old->lines->firstWhere('line_kind', '!=', 'payment')->account_id, 'amount_paisa' => $taka * 100]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => $taka * 100]]]);
        $new = Vouchers::correct($old, 'টাকার অঙ্ক ভুল', $header, $lines, $this->by);
        $this->assertSame([$old->fund_id, $old->metaValue('school_cost')], [$new->fund_id, $new->metaValue('school_cost')]);
    }
}
