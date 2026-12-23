<?php

namespace App\Modules\SalonPackages\Tests;

use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonBills\Tests\BillSetup;
use App\Modules\SalonPackages\Models\SalonCard;
use App\Modules\SalonPackages\Models\SalonCardTerm;
use App\Modules\SalonPackages\Models\SalonPlanEvent;
use App\Modules\SalonPackages\Support\Cards;
use App\Modules\SalonPackages\Support\PlanException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M42.03 Membership cards: percent off by itself, renewed under one number, cancelled, undone. Added by hand (batch 26). */
class SalonCardTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    public function test_the_card_takes_its_percent_off_by_itself_and_not_from_the_right_of_the_staff(): void
    {
        $card = $this->soldCard();
        $this->assertSame(['26000001', '2026-12-22', '2027-12-21'], [$card->number, $card->terms[0]->starts_on->toDateString(), $card->terms[0]->ends_on->toDateString()]);
        $this->assertSame(-100000, $this->balance('4958'));
        $this->assertStringStartsWith('MF', $card->terms[0]->voucher->number);

        // A clerk with no discount to give still sells at the price of the card.
        $clerk = $this->asSalonStaff('data_entry');
        $settings = (array) $this->salon->settings;
        $this->salon->forceFill(['settings' => array_replace_recursive($settings, ['sales' => ['discount_limits' => ['data_entry' => 0]]])])->save();
        $bill = Bills::create($this->salon, ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->salma->getKey(), 'services' => [['service_id' => (string) $this->facial->getKey()]],
            'goods' => [['item_id' => (string) $this->shampoo->getKey(), 'qty' => '2']], 'payments' => [['account_id' => $this->cash]], 'auto_pay' => true], (string) $clerk->getKey());
        $this->asSalonOwner();

        // 1,000 - 10% and 500 - 5%.
        $this->assertSame([137500, 12500, 12500], [$bill->total_paisa, $bill->card_paisa, $bill->discount_paisa]);
        $this->assertSame([[100000, 90000], [25000, 47500]], $bill->lines->map(fn ($l) => [$l->price_paisa, $l->net_paisa])->all());
        $this->assertSame(12500, Cards::takenOff($this->salon, '2026-12-01', '2026-12-31'));

        // Not on wish, not for others, not past its day.
        $this->assertSame(20000, $this->bill([['service_id' => $this->haircut->getKey()]], ['party_id' => (string) $this->salma->getKey(), 'use_card' => false])->total_paisa);
        $this->assertSame(20000, $this->bill([['service_id' => $this->haircut->getKey()]])->total_paisa);
        $this->clockAt('2027-12-22 12:00');
        $this->assertSame(20000, $this->bill([['service_id' => $this->haircut->getKey()]], ['party_id' => (string) $this->salma->getKey()])->total_paisa);
    }

    public function test_renewed_it_goes_on_under_the_same_number(): void
    {
        $plan = $this->cardPlan();
        $card = $this->soldCard($plan);
        $this->clockAt('2027-12-01 12:00');
        $again = Cards::sell($this->salon, $plan, $this->salma, $this->paidAll(), $this->userId);
        $this->assertTrue($again['renewed']);
        $this->assertSame([(string) $card->getKey(), '2027-12-22', '2028-12-21'], [(string) $again['card']->getKey(), $again['term']->starts_on->toDateString(), $again['term']->ends_on->toDateString()]);

        // Past its day for a year: from the day it is paid for.
        $this->clockAt('2029-12-01 12:00');
        $late = Cards::sell($this->salon, $plan, $this->salma, $this->paidAll(), $this->userId);
        $this->assertSame(['26000001', '2029-12-01'], [$late['card']->number, $late['term']->starts_on->toDateString()]);
        $this->assertSame(1, SalonCard::query()->count());

        $rina = $this->salonCustomer('রিনা', '+8801711223399');
        $this->assertSame('29000001', Cards::sell($this->salon, $plan, $rina, $this->paidAll(), $this->userId)['card']->number);
    }

    public function test_the_same_form_sent_twice_is_one_card(): void
    {
        $plan = $this->cardPlan();
        $form = $this->paidAll();
        $one = Cards::sell($this->salon, $plan, $this->salma, $form, $this->userId);
        $two = Cards::sell($this->salon, $plan, $this->salma, $form, $this->userId);
        $this->assertSame([(string) $one['term']->getKey(), 1], [(string) $two['term']->getKey(), SalonCardTerm::query()->count()]);
        $this->assertSame(100000, $this->balance('1010'));
    }

    public function test_cancelled_with_money_back_and_that_undone(): void
    {
        $card = $this->soldCard();
        try {
            Cards::cancel($card, ['back' => '1100', 'account_id' => $this->cash, 'reason' => 'চলে যাচ্ছেন'], $this->userId);
            $this->fail('More than was paid went back.');
        } catch (PlanException $e) {
            $this->assertSame('back_over', $e->reason);
        }

        Cards::cancel($card, ['back' => '600', 'account_id' => $this->cash, 'reason' => 'চলে যাচ্ছেন'], $this->userId);
        $this->assertSame([40000, -40000, 'cancelled'], [$this->balance('1010'), $this->balance('4958'), $card->refresh()->load('terms')->standing()]);
        $this->assertNull(Cards::termFor($this->salon, (string) $this->salma->getKey()));

        Vouchers::reverse(SalonPlanEvent::query()->sole()->voucher, 'ভুল করে বাতিল', $this->userId);
        $this->assertSame('valid', $card->refresh()->load('terms')->standing());
        $this->assertSame(-100000, $this->balance('4958'));

        // Without money there is no voucher; a new card in between stands in the way of undoing.
        $event = Cards::cancel($card, ['back' => '0', 'reason' => 'চলে যাচ্ছেন'], $this->userId);
        $this->assertNull($event->voucher_id);
        $this->soldCard($this->cardPlan(['name' => 'রুপালি কার্ড']));
        $this->expectExceptionObject(new PlanException('card_other'));
        Cards::reopen($event);
    }

    public function test_the_fee_is_undone_only_before_the_card_took_something_off(): void
    {
        $card = $this->soldCard();
        $bill = $this->bill([['service_id' => $this->haircut->getKey()]], ['party_id' => (string) $this->salma->getKey()]);
        $this->assertSame(18000, $bill->total_paisa);

        try {
            Vouchers::reverse($card->terms[0]->voucher, 'ভুল গ্রাহকের কার্ড', $this->userId);
            $this->fail('The fee was undone under a bill.');
        } catch (VoucherException $e) {
            $this->assertStringNotContainsString('salon_packages', $e->getMessage());
        }

        Bills::reverse($bill, 'আগে বিলটা বাতিল', $this->userId);
        Vouchers::reverse($card->terms[0]->voucher, 'ভুল গ্রাহকের কার্ড', $this->userId);
        $this->assertSame([SalonCard::CANCELLED, 0], [$card->refresh()->state, $this->balance('4958')]);
    }

    /** Batch 27: renewing and cancelling the same card wait for one another; else the new time could hang on a cancelled card. */
    public function test_cancelling_waits_for_a_renewal_at_the_same_moment(): void
    {
        $card = $this->soldCard();
        $first = null;
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$first) {
            $first ??= [$q->sql, $q->bindings];
        });
        Cards::cancel($card, ['back' => '0', 'reason' => 'আর লাগবে না'], $this->userId);
        $this->assertSame(['select pg_advisory_xact_lock(hashtext(?))', ['salon.cards:'.$this->salon->getKey()]], $first);
    }
}
