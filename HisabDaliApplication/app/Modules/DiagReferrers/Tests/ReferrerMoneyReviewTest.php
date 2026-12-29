<?php

namespace App\Modules\DiagReferrers\Tests;

use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagReady\Support\Ready;
use App\Modules\DiagReferrers\Models\DiagReferral;
use App\Modules\DiagReferrers\Models\DiagReferralGate;
use App\Modules\DiagReferrers\Models\DiagReferralLine;
use App\Modules\DiagReferrers\Models\DiagReferrer;
use App\Modules\DiagReferrers\Support\ReferralGates;
use App\Modules\DiagReferrers\Support\ReferralRates;
use App\Modules\DiagReferrers\Support\Referrals;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M77.03 Money of referring doctors when bills change after they were counted: a receipt taken back, a discount put right, the gate shut in between, other dues of the same person. Added by hand (batch 45, review). */
class ReferrerMoneyReviewTest extends TestCase
{
    use CentreSetup;
    use RefreshDatabase;

    private DiagReferrer $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
        $this->openFees();
        $this->doctor = $this->doctor();
        ReferralRates::add($this->centre, ['how' => 'percent', 'percent' => '10', 'starts_on' => '2027-01-01'], $this->by());
    }

    private function sent(int $taka, array $more = []): DiagBill
    {
        return $this->ready($this->bill([$this->test('নমুনা '.Str::random(6), $taka)], $more + ['referrer_id' => (string) $this->doctor->id]));
    }

    private function total(string $until = '2027-01-12'): int
    {
        return Referrals::preview($this->centre, $this->doctor, $until)['total'];
    }

    private function reckon(): DiagReferral
    {
        return Referrals::write($this->centre, $this->doctor, '2027-01-12', $this->total(), (string) Str::uuid(), $this->by());
    }

    private function key(): string
    {
        return (string) Str::uuid();
    }

    public function test_a_receipt_taken_back_after_the_reckoning_comes_off_and_comes_again_when_it_is_paid(): void
    {
        $bill = $this->sent(1000);
        $this->assertSame(10000, $this->reckon()->total_paisa);
        // Written on the wrong bill: nothing was paid for this one.
        Bills::undoMoney($bill->money()->sole(), 'wrong_bill', $this->by());
        $this->assertSame(-10000, $this->total());
        // The next one: 300 without the 100.
        $this->sent(3000);
        $two = $this->reckon();
        $this->assertSame([20000, 30000], [$two->total_paisa, $this->ledger('2010')]);
        $this->assertSame(0, $this->total());

        // 400 of it is paid, then the rest: 40, then 60 more; never counted twice.
        Bills::take($bill, ['paisa' => 40000, 'account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $this->assertSame(4000, $this->total());
        Bills::take($bill, ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $this->assertSame(10000, $this->total());
        $page = $this->whole($this->get(route('panel.diag_referrers.look', $this->doctor)))->assertSee('আগের হিসাবে যোগ');
        $this->assertStringContainsString('value="10000"', (string) $page->getContent());
        $three = $this->reckon();
        $this->assertSame([40000, 0], [$this->ledger('2010'), $this->total()]);
        $this->whole($this->get(route('panel.diag_referrers.referral', $three)))->assertSee('আগের হিসাবে যোগ');
        $this->whole($this->withSession(['locale' => 'en'])->get(route('panel.diag_referrers.statement', $this->doctor)))->assertSee('Added to an earlier reckoning')->assertSee('Off an earlier reckoning');

        // Back in the other order only; then nothing is left.
        $this->refused('later_first', fn () => Referrals::undo(DiagReferral::query()->where('total_paisa', 10000)->orderBy('created_at')->first(), 'ভুল হয়েছিল', $this->by()));

        foreach ([$three, $two, DiagReferral::query()->where('total_paisa', 10000)->whereKeyNot($three->getKey())->sole()] as $row) {
            Referrals::undo($row, 'ভুল হয়েছিল', $this->by());
        }

        $this->assertSame([0, 0, 0], [$this->ledger('2010'), $this->ledger('5948'), DiagReferralLine::query()->where('stands', true)->count()]);
        $this->assertSame(40000, $this->total());
    }

    public function test_a_discount_put_right_in_both_directions(): void
    {
        $bill = $this->sent(1000);
        $this->reckon();
        $less = fn (int $taka) => Bills::less($bill, ['less' => $taka * 100, 'why' => 'known', 'account_id' => $this->till(), 'form_key' => $this->key()], $this->by(), true);
        $less(400);
        $this->assertSame(-4000, $this->total());
        $this->sent(1000);
        $this->assertSame(6000, $this->reckon()->total_paisa);
        // The 400 was a slip and is only 100: it is owed first, then paid.
        $less(100);
        $this->assertSame([30000, 0], [Bills::owed($bill), $this->total()]);
        Bills::take($bill, ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $this->assertSame(3000, $this->total());
        $this->reckon();
        // 900 + 1000 were paid: 190.
        $this->assertSame([19000, 0], [$this->ledger('2010'), $this->total()]);
        // The whole bill goes.
        Ready::unmark($this->centre, $bill, $bill->lines()->pluck('id')->map(strval(...))->all(), $this->by());
        Bills::cancel($bill, ['why' => 'not_done', 'account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $this->assertSame(-9000, $this->total());
    }

    public function test_a_rate_that_changed_or_went_does_not_touch_what_was_counted(): void
    {
        $bill = $this->sent(1000);
        $this->reckon();
        ReferralRates::all($this->centre)->each(fn ($r) => ReferralRates::remove($this->centre, (string) $r->id));
        ReferralRates::add($this->centre, ['how' => 'percent', 'percent' => '50', 'starts_on' => '2027-01-01'], $this->by());
        $this->assertSame(0, $this->total());
        Bills::less($bill, ['less' => 50000, 'why' => 'known', 'account_id' => $this->till(), 'form_key' => $this->key()], $this->by(), true);
        // By the 10 of then, not by the 50 of now.
        $this->assertSame(-5000, $this->total());
    }

    public function test_bills_of_days_when_it_was_shut_are_never_counted(): void
    {
        $this->sent(1000);
        ReferralGates::shut(DiagReferralGate::query()->notShut()->sole(), 'পরীক্ষার জন্য', $this->signInAdmin());
        $this->asOwner();
        Carbon::setTestNow(Carbon::parse('2027-01-20 11:00', 'Asia/Dhaka')->utc());
        $this->sent(2000, ['day' => '2027-01-20']);
        Carbon::setTestNow(Carbon::parse('2027-01-25 11:00', 'Asia/Dhaka')->utc());
        $this->openFees('2027-01-24');
        $this->sent(4000, ['day' => '2027-01-25']);
        // 100 of the first time and 400 of now, not the 200 between.
        $all = Referrals::preview($this->centre, $this->doctor, '2027-01-25');
        $this->assertSame([50000, 1, 0], [$all['total'], $all['shut'], $all['no_rate']]);
        $this->whole($this->get(route('panel.diag_referrers.look', $this->doctor)))->assertSee('যখন এই হিসাব বন্ধ ছিল');
        $this->whole($this->withSession(['locale' => 'en'])->get(route('panel.diag_referrers.look', $this->doctor)))->assertSee('when this account was shut');
    }

    public function test_other_dues_of_the_same_person_are_no_money_for_tests(): void
    {
        // He is owed 500 for something else, on credit.
        $account = SystemAccounts::ensure($this->centre, '5290');
        Posting::post($this->centre, '2027-01-12', [['account' => (string) $account->id, 'debit' => 50000], ['account' => $this->till('2010'), 'credit' => 50000, 'party_id' => (string) $this->doctor->party_id]], ['type' => 'manual', 'id' => $this->key()], userId: $this->by());
        $this->sent(1000);
        $one = $this->reckon();
        $this->assertSame([60000, 10000], [$this->ledger('2010'), Referrals::owed($this->centre, $this->doctor)]);
        $give = fn (int $taka) => Referrals::give($this->centre, $this->doctor, $taka * 100, ['account_id' => $this->till(), 'day' => '2027-01-12', 'form_key' => $this->key()], $this->by());
        $this->refused('too_much', fn () => $give(101));
        $give(100);
        // The money of this one was given: that goes first, whatever else he is owed.
        $this->refused('money_first', fn () => Referrals::undo($one, 'ভুল হয়েছিল', $this->by()));
        $this->assertSame([50000, 0], [$this->ledger('2010'), Referrals::statement($this->centre, $this->doctor, '2027-01-01', '2027-01-31')['after']]);
    }
}
