<?php

namespace App\Modules\DiagBills\Tests;

use App\Models\Voucher;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Models\DiagBillLine;
use App\Modules\DiagBills\Models\DiagBillMoney;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagBills\Support\DiagBillSettings;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M77.02 The sums of a bill to the paisa: shares, money, tests left out, money back, taking back, against the ledger. Added by hand (batch 45). */
class DiagBillTest extends TestCase
{
    use DiagSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    /** @param \Closure(): mixed $do */
    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (ChamberException $e) {
            $this->assertSame($reason, $e->reason, $e->userMessage());
            $this->assertStringNotContainsString('diag_bills.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** gross, less, net, paid, owed, over in taka */
    private function sums(DiagBill $bill): array
    {
        $bill->refresh();
        $lines = DiagBillLine::query()->where('bill_id', $bill->getKey())->where('state', 'on')->get();
        $this->assertSame([$bill->gross_paisa, $bill->less_paisa], [(int) $lines->sum('price_paisa'), (int) $lines->sum('less_paisa')]);

        return array_map(fn (int $p) => $p / 100, array_values(Bills::of($bill)));
    }

    public function test_less_is_shared_out_to_the_paisa(): void
    {
        $this->assertSame([3334, 3333, 3333], Bills::shares([10000, 10000, 10000], 10000));
        $this->assertSame([0, 0], Bills::shares([0, 0], 0));
        $this->assertSame([100, 0, 50], Bills::shares([100, 0, 50], 150));

        foreach ([[[40000, 15000, 90000], 1], [[33333, 1, 99999], 12345], [[7, 11, 13], 30]] as [$prices, $less]) {
            $shares = Bills::shares($prices, $less);
            $this->assertSame($less, array_sum($shares));
            foreach ($prices as $i => $p) {
                $this->assertTrue($shares[$i] >= 0 && $shares[$i] <= $p);
            }
        }

        $bill = $this->bill([$this->diagTest('A', 100), $this->diagTest('B', 100), $this->diagTest('C', 100)], ['less' => 10000, 'less_why' => 'poor']);
        $this->assertSame([300.0, 100.0, 200.0, 0.0, 200.0, 0.0], array_map(floatval(...), $this->sums($bill)));
        $this->assertSame(20000, Bills::owed($bill));
        // Percent, rounded down to the paisa.
        $this->assertSame(3333, $this->bill([$this->diagTest('D', 333)], ['less_percent' => '10.01', 'less_why' => 'staff'])->less_paisa);
    }

    public function test_a_bill_keeps_its_prices_and_is_written_once(): void
    {
        $test = $this->diagTest('A', 400, 'blood', 5);
        $data = ['tests' => [(string) $test->getKey(), (string) $test->getKey()], 'whole' => true, 'account_id' => $this->till(), 'form_key' => $this->key()];
        $bill = Bills::write($this->centre, $data, $this->by());
        $this->assertTrue($bill->is(Bills::write($this->centre, $data, $this->by())));
        $this->assertSame([1, 1, 1, 1], [DiagBill::query()->count(), DiagBillLine::query()->count(), DiagBillMoney::query()->count(), Voucher::query()->count()]);
        $this->assertSame([400.0, -400.0], [$this->ledger('4999'), $this->ledger('1010')]);
        $this->assertSame('2027-01-20 16:00', $bill->ready_by->timezone('Asia/Dhaka')->format('Y-m-d H:i'));

        Tests::save($this->centre, $test, ['name' => 'A', 'kind' => 'blood', 'price_paisa' => 50000], $this->by());
        $this->assertSame([400.0, 50000], [$this->ledger('4999'), $this->bill([$test])->net_paisa]);
        $this->assertSame([40000, 'বিল ১', 'Bill 1'], [$bill->refresh()->net_paisa, $bill->label('bn'), $bill->label('en')]);
        // An older day has the price of that day.
        $this->assertSame(40000, $this->bill([$test], ['day' => '2027-01-19'])->net_paisa);
        $voucher = Voucher::query()->sole();
        $this->assertSame(['diag_receipt', null, null], [$voucher->voucher_type, $voucher->party_id, $voucher->notes]);
        $this->assertStringStartsWith('DF', $voucher->number);
    }

    public function test_what_a_bill_refuses(): void
    {
        $test = $this->diagTest('A', 400);
        $later = $this->diagTest('L', 400, 'blood', null, '2027-02-01');
        $this->refused('no_tests', fn () => $this->bill([]));
        $this->refused('no_price', fn () => $this->bill([$later]));
        $this->refused('day_later', fn () => $this->bill([$test], ['day' => '2027-01-21']));
        $this->refused('less_over', fn () => $this->bill([$test], ['less' => 40001, 'less_why' => 'poor']));
        $this->refused('less_why', fn () => $this->bill([$test], ['less' => 100]));
        $this->refused('less_much', fn () => $this->bill([$test], ['less' => 100, 'less_why' => 'poor'], false));
        $this->refused('paid_over', fn () => $this->bill([$test], ['less' => 100, 'less_why' => 'poor', 'paid' => 40000, 'account_id' => $this->till()]));
        $this->refused('account', fn () => $this->bill([$test], ['paid' => 100]));
        $this->refused('shut', fn () => $this->bill([$test], ['patient_id' => $this->key()]));
        $this->refused('referrer', fn () => $this->bill([$test], ['referrer_id' => $this->key()]));
        $this->refused('ready_by', fn () => $this->bill([$test], ['ready_by' => '2027-01-19 20:00']));
        Tests::setActive($test, false);
        $this->refused('test', fn () => $this->bill([$test]));
        $this->assertSame([0, 0], [DiagBill::query()->count(), Voucher::query()->count()]);
        // The desk may go as far as the owner says, and no paisa more.
        Tests::setActive($test, true);
        DiagBillSettings::save($this->centre, ['less_percent' => 10]);
        $this->refused('less_much', fn () => $this->bill([$test], ['less' => 4001, 'less_why' => 'poor'], false));
        $this->assertSame(36000, $this->bill([$test], ['less' => 4000, 'less_why' => 'poor'], false)->net_paisa);
    }

    public function test_money_ahead_then_the_rest(): void
    {
        $bill = $this->bill([$this->diagTest('A', 400), $this->diagTest('B', 600)], ['paid' => 30000, 'account_id' => $this->till(), 'day' => '2027-01-18']);
        $key = $this->key();
        $this->refused('paid_over', fn () => Bills::take($bill, ['paisa' => 70001, 'account_id' => $this->till(), 'form_key' => $this->key()], $this->by()));
        $this->refused('day_before', fn () => Bills::take($bill, ['paisa' => 100, 'day' => '2027-01-17', 'account_id' => $this->till(), 'form_key' => $this->key()], $this->by()));
        $some = Bills::take($bill, ['paisa' => 20000, 'account_id' => $this->till(), 'form_key' => $key], $this->by());
        $this->assertTrue($some->is(Bills::take($bill, ['paisa' => 20000, 'account_id' => $this->till(), 'form_key' => $key], $this->by())));
        $this->assertSame([50000, ['n' => 1, 'paisa' => 50000]], [Bills::owed($bill), Bills::owedTotal($this->centre)]);
        $rest = Bills::take($bill, ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $this->assertSame([50000, 3, 0], [$rest->amount_paisa, $rest->number, Bills::owed($bill)]);
        $this->refused('nothing', fn () => Bills::take($bill, ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by()));
        $this->assertSame([1000.0, -1000.0, 0], [$this->ledger('4999'), $this->ledger('1010'), Bills::withOwed($this->centre)->count()]);
    }

    public function test_a_test_is_left_out(): void
    {
        [$a, $b, $c] = [$this->diagTest('A', 400), $this->diagTest('B', 600), $this->diagTest('C', 1000)];
        // Paid 700 of 1,800: without C (900) there are 200 owed, and nothing goes back.
        $bill = $this->bill([$a, $b, $c], ['less' => 20000, 'less_why' => 'poor', 'paid' => 70000, 'account_id' => $this->till()]);
        $line = fn ($t) => $bill->lines()->where('test_id', $t->getKey())->sole();
        Bills::drop($line($c), ['form_key' => $this->key()], $this->by());
        $this->assertEquals([1000, 100, 900, 700, 200, 0], $this->sums($bill));
        $this->refused('dropped', fn () => Bills::drop($line($c), ['form_key' => $this->key()], $this->by()));

        // B costs 540 of the 900: 340 of the 700 go back in the same press.
        $this->refused('account_back', fn () => Bills::drop($line($b), ['form_key' => $this->key()], $this->by()));
        $this->assertEquals([1000, 100, 900, 700, 200, 0], $this->sums($bill));
        $key = $this->key();
        Bills::drop($line($b), ['account_id' => $this->till(), 'form_key' => $key], $this->by());
        Bills::drop($line($b), ['account_id' => $this->till(), 'form_key' => $key], $this->by());
        $this->assertEquals([400, 40, 360, 360, 0, 0], $this->sums($bill));
        $this->assertSame([360.0, -360.0, 1], [$this->ledger('4999'), $this->ledger('1010'), Voucher::query()->where('voucher_type', 'diag_refund')->count()]);
        $this->assertStringStartsWith('DK', Voucher::query()->where('voucher_type', 'diag_refund')->value('number'));

        // The last one: then the bill as a whole. A line with papers stays.
        $this->refused('last_line', fn () => Bills::drop($line($a), ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by()));
        $other = $this->bill([$a, $b]);
        $other->lines()->first()->forceFill(['ready_at' => now()])->save();
        $this->refused('ready', fn () => Bills::drop($other->lines()->first(), ['form_key' => $this->key()], $this->by()));
        $this->refused('ready', fn () => Bills::cancel($other, ['why' => 'other', 'form_key' => $this->key()], $this->by()));
    }

    public function test_more_discount_later(): void
    {
        $bill = $this->bill([$this->diagTest('A', 400), $this->diagTest('B', 600)], ['paid' => 90000, 'account_id' => $this->till()]);
        $less = fn (int $taka, array $more = [], bool $may = true) => Bills::less($bill, $more + ['less' => $taka * 100, 'why' => 'known', 'form_key' => $this->key()], $this->by(), $may);
        $this->refused('less_much', fn () => $less(50, [], false));
        $less(50);
        $this->assertEquals([1000, 50, 950, 900, 50, 0], $this->sums($bill));
        // Under what was paid: only together with the money.
        $this->refused('less_paid', fn () => $less(200));
        $less(200, ['account_id' => $this->till()]);
        $this->assertEquals([1000, 200, 800, 800, 0, 0], $this->sums($bill));
        $this->assertSame(800.0, $this->ledger('4999'));
        // A slip is put right by whoever manages the bills.
        DiagBillSettings::save($this->centre, ['less_percent' => 50]);
        $this->refused('less_down', fn () => $less(20, [], false));
        $less(20);
        $this->assertEquals([1000, 20, 980, 800, 180, 0], $this->sums($bill));
        $less(0);
        $this->assertSame(null, $bill->refresh()->less_why);
    }

    public function test_the_whole_bill_is_taken_back(): void
    {
        $bill = $this->bill([$this->diagTest('A', 400), $this->diagTest('B', 600)], ['paid' => 25000, 'account_id' => $this->till()]);
        $this->refused('account_back', fn () => Bills::cancel($bill, ['why' => 'not_done', 'form_key' => $this->key()], $this->by()));
        $key = $this->key();
        Bills::cancel($bill, ['why' => 'not_done', 'account_id' => $this->till(), 'form_key' => $key], $this->by());
        Bills::cancel($bill, ['why' => 'not_done', 'account_id' => $this->till(), 'form_key' => $key], $this->by());
        $this->refused('cancelled', fn () => Bills::cancel($bill, ['why' => 'not_done', 'form_key' => $this->key()], $this->by()));
        $this->refused('cancelled', fn () => Bills::take($bill, ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by()));
        $this->assertEquals([0, 0, 0, 0, 0, 0], $this->sums($bill));
        $this->assertSame(['cancelled', 0.0, 0.0, 0], [$bill->state, $this->ledger('4999'), $this->ledger('1010'), Bills::owed($bill)]);
        // Nothing was paid: no money, no account asked; and a number is never used twice.
        $free = $this->bill([Tests::query($this->centre)->first()]);
        Bills::cancel($free, ['why' => 'twice', 'form_key' => $this->key()], $this->by());
        $this->assertSame([2, 3], [Voucher::query()->count(), $this->bill([Tests::query($this->centre)->first()])->number]);
    }

    public function test_money_is_taken_back_here_and_from_the_page_of_vouchers(): void
    {
        $bill = $this->bill([$this->diagTest('A', 400), $this->diagTest('B', 600)], ['whole' => true, 'account_id' => $this->till()]);
        $in = $bill->money()->sole();
        Bills::undoMoney($in, 'wrong_account', $this->by());
        $this->assertSame([100000, 0.0, false], [Bills::owed($bill), $this->ledger('4999'), $in->stands()]);
        $this->refused('undone', fn () => Bills::undoMoney($in, 'other', $this->by()));

        $again = Bills::take($bill, ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        Bills::drop($bill->lines()->get()->last(), ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $back = $bill->money()->where('kind', 'back')->sole();
        // Money was given back out of it: that goes first, on both pages.
        $this->refused('money_first', fn () => Bills::undoMoney($again, 'other', $this->by()));

        try {
            Vouchers::reverse(Voucher::query()->findOrFail($again->voucher_id), 'ভুল করে লেখা হয়েছিল', $this->by());
            $this->fail('The keeper let it go.');
        } catch (VoucherException $e) {
            $this->assertSame(__('diag_bills.errors.money_first'), Vouchers::message($e));
        }

        // Not given back after all: it stands as too much, and goes back with one press.
        Vouchers::reverse(Voucher::query()->findOrFail($back->voucher_id), 'টাকা দেওয়া হয়নি', $this->by());
        $this->assertEquals([400, 0, 400, 1000, 0, 600], $this->sums($bill));
        Bills::back($bill, ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $this->refused('nothing_back', fn () => Bills::back($bill, ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by()));
        $this->assertEquals([400, 0, 400, 400, 0, 0], $this->sums($bill));
        $this->assertSame([400.0, -400.0], [$this->ledger('4999'), $this->ledger('1010')]);
        $this->assertSame(0, DB::table('ledger_lines')->whereNotNull('party_id')->count());

        // Every reason of the list is good enough for the books.
        foreach (Bills::UNDO as $why) {
            $free = $this->bill([Tests::query($this->centre)->first()], ['whole' => true, 'account_id' => $this->till()]);
            Bills::undoMoney($free->money()->sole(), $why, $this->by());
            $this->assertSame(40000, Bills::owed($free));
        }
    }

    public function test_a_closed_account_forgets_who_had_which_test(): void
    {
        $this->bill([$this->diagTest('A', 400)], ['whole' => true, 'account_id' => $this->till()]);
        Bills::forget($this->by());
        $this->assertSame(1, DB::table('diag_bills')->count());
        DB::table('businesses')->where('id', $this->centre->getKey())->update(['status' => 'closed']);
        Bills::forget($this->by());
        $this->assertSame([0, 0, 0, 1], [DB::table('diag_bills')->count(), DB::table('diag_bill_lines')->count(), DB::table('diag_bill_money')->count(), DB::table('vouchers')->count()]);
        Carbon::setTestNow();
    }
}
