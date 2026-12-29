<?php

namespace App\Modules\DiagBills\Tests;

use App\Models\Voucher;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Models\DiagBillMoney;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagIncome\Support\IncomeBook;
use App\Modules\DiagTests\Support\Tests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** M77.02 Bills in every order: many steps by chance with the books beside them, a receipt and a refund undone, closed months, older days, two forms at once. Added by hand (batch 45, review). */
class DiagBillMoneyReviewTest extends TestCase
{
    use DiagSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    /** What has to be true of a bill after every step. */
    private function sound(DiagBill $bill): void
    {
        $bill = $bill->fresh();
        $live = $bill->live()->get();
        $paid = (int) $bill->money()->standing()->get()->sum(fn (DiagBillMoney $m) => $m->signed());
        $this->assertSame([$bill->gross_paisa, $bill->less_paisa, $bill->net_paisa, $paid], [(int) $live->sum('price_paisa'), (int) $live->sum('less_paisa'), (int) $live->sum(fn ($l) => $l->net()), Bills::paid($bill)]);
        $this->assertGreaterThanOrEqual(0, $paid);
        $live->each(fn ($l) => $this->assertTrue($l->less_paisa >= 0 && $l->less_paisa <= $l->price_paisa));
        $this->assertSame(round($paid / 100, 2), round($this->ledger('4999'), 2));
        $this->assertSame(round(-$paid / 100, 2), round($this->ledger('1010'), 2));
    }

    public function test_three_hundred_steps_by_chance_keep_bill_and_books_together(): void
    {
        mt_srand(4577);
        $tests = array_map(fn (int $i) => $this->diagTest('T'.$i, [333, 1, 1050, 77, 0, 499][$i]), range(0, 5));
        $bill = $this->bill($tests, ['less' => 12347, 'less_why' => 'poor', 'paid' => 50001, 'account_id' => $this->till()]);
        $done = [];

        for ($i = 0; $i < 300; $i++) {
            $what = ['take', 'less', 'undo', 'undo', 'back', 'less', 'take', 'page'][mt_rand(0, 7)];
            $what = $i % 60 === 59 ? ($i === 299 ? 'cancel' : 'drop') : $what;
            $form = ['account_id' => $this->till(), 'form_key' => $this->key()];
            $one = $bill->money()->standing()->inRandomOrder(mt_rand())->first();

            try {
                match ($what) {
                    'take' => Bills::take($bill, $form + ['paisa' => mt_rand(1, 90000)], $this->by()),
                    'less' => Bills::less($bill, $form + ['less' => mt_rand(0, max(0, $bill->gross_paisa)), 'why' => 'known'], $this->by(), true),
                    'back' => Bills::back($bill, $form, $this->by()),
                    'drop' => Bills::drop($bill->live()->first(), $form, $this->by()),
                    'cancel' => Bills::cancel($bill, $form + ['why' => 'other'], $this->by()),
                    'undo' => $one && Bills::undoMoney($one, 'other', $this->by()),
                    'page' => $one && $this->post(route('panel.vouchers.reverse', $one->voucher_id), ['reason' => 'ভুল হয়েছিল']),
                };
                $done[$what] = ($done[$what] ?? 0) + 1;
            } catch (ChamberException $e) {
                $this->assertContains($e->reason, ['paid_over', 'nothing', 'money_first', 'nothing_back']);
            }

            $i % 5 === 0 && $this->sound($bill);
            $bill->refresh();
        }

        $this->sound($bill);
        $this->assertCount(7, $done);
        $this->assertSame(['cancelled', 0, 0], [$bill->state, Bills::owed($bill), Bills::paid($bill)]);
        $this->assertSame(0, Voucher::query()->where('status', 'posted')->whereNotIn('id', DiagBillMoney::query()->standing()->select('voucher_id'))->count());
    }

    public function test_a_closed_month(): void
    {
        [$a, $b] = [$this->diagTest('A', 400), $this->diagTest('B', 600)];
        $bill = $this->bill([$a, $b], ['whole' => true, 'account_id' => $this->till(), 'day' => '2027-01-05']);
        $open = $this->bill([$a], ['day' => '2027-01-06']);
        Carbon::setTestNow(Carbon::parse('2027-02-03 11:00', 'Asia/Dhaka')->utc());
        $this->centre->forceFill(['lock_date' => '2027-01-31'])->save();

        // Money on a closed day is refused and leaves nothing; today it is taken.
        $this->post(route('panel.diag_bills.take', $open), ['paid' => '৪০০', 'day' => '২০২৭-০১-২০', 'account_id' => $this->till(), 'form_key' => $this->key()])->assertSessionHasErrors('form');
        $this->assertSame(40000, Bills::owed($open));
        $this->post(route('panel.diag_bills.take', $open), ['paid' => '৪০০', 'account_id' => $this->till(), 'form_key' => $this->key()])->assertSessionHasNoErrors();
        // So is a new bill of a closed day that is paid.
        $this->post(route('panel.diag_bills.store'), ['tests' => [(string) $a->id], 'pay' => 'whole', 'day' => '2027-01-09', 'account_id' => $this->till(), 'form_key' => $this->key()])->assertSessionHasErrors('form');
        $this->assertSame(2, DiagBill::query()->count());

        // A test left out today gives its money back today; the old receipt undone moves today's side to the first open day.
        Bills::drop($bill->live()->get()->last(), ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $back = $bill->money()->where('kind', 'back')->sole();
        Bills::undoMoney($back, 'other', $this->by());
        Bills::undoMoney($bill->money()->where('kind', 'in')->sole(), 'wrong_bill', $this->by());
        $this->assertSame([400.0, 40000], [$this->ledger('4999'), Bills::owed($bill->fresh())]);

        // The page of income: each month as the books have it, closed January unchanged.
        foreach ([['2027-01-01', '2027-01-31', 100000], ['2027-02-01', '2027-02-03', -60000]] as [$from, $until, $taken]) {
            $sum = IncomeBook::total(IncomeBook::days($this->centre, $from, $until));
            $this->assertSame($taken, $sum['taken'], $from);
            $this->assertSame($taken, array_sum(IncomeBook::places($this->centre, $from, $until)), $from);
            $this->assertSame($taken, $sum['left'], $from);
            $this->whole($this->get(route('panel.diag_income.index', ['period' => 'custom', 'from' => $from, 'to' => $until])))->assertSee(__('diag_income.moved', [], 'bn'));
        }
    }

    public function test_the_same_form_twice_and_two_forms_at_once(): void
    {
        [$a, $b] = [$this->diagTest('A', 400), $this->diagTest('B', 600)];
        $bill = $this->bill([$a, $b], ['less_percent' => '33.33', 'less_why' => 'known']);
        // 333.30 of 1,000: 133.32 and 199.98.
        $this->assertSame([33330, [13332, 19998]], [$bill->less_paisa, $bill->live()->pluck('less_paisa')->all()]);
        // Two desks have the page open: both take all that is owed.
        foreach ([true, false] as $first) {
            $answer = $this->post(route('panel.diag_bills.take', $bill), ['paid' => '666.70', 'account_id' => $this->till(), 'form_key' => $this->key()]);
            $first ? $answer->assertSessionHasNoErrors() : $answer->assertSessionHasErrors('form');
        }
        $this->assertSame(666.7, $this->ledger('4999'));
        // The page of the bill was opened before the money came: the test goes only with a word about the money.
        $line = $bill->live()->first();
        $this->post(route('panel.diag_bills.drop', [$bill, $line]), ['form_key' => $this->key()])->assertSessionHasErrors('account_id');
        $key = $this->key();
        foreach ([1, 2] as $ignored) {
            $this->post(route('panel.diag_bills.drop', [$bill, $line]), ['account_id' => $this->till(), 'form_key' => $key])->assertSessionHasNoErrors();
        }
        $this->assertSame([400.02, 40002, 1], [$this->ledger('4999'), $bill->fresh()->net_paisa, $bill->money()->where('kind', 'back')->count()]);
    }

    public function test_an_older_day_takes_the_price_of_that_day_and_an_old_bill_keeps_its_own(): void
    {
        $test = $this->diagTest('A', 400);
        Tests::save($this->centre, $test, ['name' => 'A', 'kind' => 'blood', 'price_paisa' => 55000, 'starts_on' => '2027-01-15'], $this->by());
        Tests::save($this->centre, $test, ['name' => 'A', 'kind' => 'blood', 'price_paisa' => 70000, 'starts_on' => '2027-01-21'], $this->by());
        $nets = array_map(fn (string $day) => $this->bill([$test], ['day' => $day])->net_paisa, ['2027-01-14', '2027-01-15', '2027-01-20']);
        $this->assertSame([40000, 55000, 55000], $nets);
        Tests::save($this->centre, $test, ['name' => 'A', 'kind' => 'blood', 'price_paisa' => 60000], $this->by());
        $this->assertSame([40000, 55000, 55000, 60000], [...DiagBill::query()->orderBy('number')->pluck('net_paisa')->all(), $this->bill([$test])->net_paisa]);
        // A day before the first price: refused.
        $this->post(route('panel.diag_bills.store'), ['tests' => [(string) $test->id], 'pay' => 'later', 'day' => '2026-12-31', 'form_key' => $this->key()])->assertSessionHasErrors('tests');
    }
}
