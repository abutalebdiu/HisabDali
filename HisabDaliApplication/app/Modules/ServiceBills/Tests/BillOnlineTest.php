<?php

namespace App\Modules\ServiceBills\Tests;

use App\Models\User;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillPayment;
use App\Modules\ServiceBills\Support\BillOnline;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.09 A buyer pays the bill of a service online: the exact sum, once, and what goes back. Added by hand (batch 23). */
class BillOnlineTest extends TestCase
{
    use BillOnlineTestSetup, RefreshDatabase;

    private function partial(ServiceBill $bill, string $name = 'pay_online'): string
    {
        return view('service_bills::partials.'.$name, ['bill' => $bill->fresh(['booking'])])->render();
    }

    public function test_the_buyer_pays_what_is_left_and_the_bill_is_paid(): void
    {
        $bill = $this->bill($this->fees());
        $this->assertSame([52000, true], [$bill->total_paisa, BillOnline::can($bill)]);
        Bills::take($bill, 'cash', 12000, null, (string) Str::uuid(), null);
        $this->asBuyer();
        $this->assertStringContainsString('৳৪০০', $this->partial($bill));
        $this->get(route('services.booking', $bill->booking->number))->assertOk();

        // A sum in the form changes nothing.
        $this->press($bill, 'test', ['amount' => '1', 'amount_paisa' => 100])->assertSessionHasNoErrors()->assertRedirect($this->last()->pay_url);
        $payment = $this->last();
        $this->assertSame(['service_bill', 40000, (string) $bill->id, (string) $this->cool->business_id, (string) $this->buyer->id, null, 'waiting'],
            [$payment->purpose, $payment->amount_paisa, $payment->about_id, $payment->business_id, $payment->user_id, $payment->shop_order_id, $payment->state]);
        // Pressed twice: the same try goes on.
        $this->press($bill)->assertRedirect($payment->pay_url);
        $this->assertSame(1, OnlinePayment::query()->count());
        $this->assertStringContainsString(__('service_online.asking'), $this->partial($bill));
        $this->assertTrue(BillOnline::running($bill));
        $this->assertStringContainsString(__('service_online.panel.running'), $this->partial($bill, 'online_money'));

        $this->pays($payment, txn: 'BK7X9');
        $bill->refresh();
        $row = ServiceBillPayment::query()->where('method', 'online')->sole();
        $this->assertSame([ServiceBill::PAID, 52000, 0, 40000, (string) $payment->id], [$bill->state, $bill->paid_paisa, $bill->left(), $row->amount_paisa, $row->online_payment_id]);
        $hold = $this->hold($bill);
        $this->assertSame([PaymentHold::HELD, 40000, (string) $this->cool->business_id, null], [$hold->state, $hold->amount_paisa, (string) $hold->business_id, $hold->seller_order_id]);
        $this->assertSame(now()->addDay()->toDateTimeString(), $hold->release_from->toDateTimeString());
        $this->assertSame([false, false], [BillOnline::can($bill), BillOnline::running($bill)]);

        // The notice of the company, the job and the buyer's back button change nothing more.
        $this->get(route('shop.pay.back', $payment->id))->assertRedirect();
        OnlinePayments::settle($payment->refresh());
        $this->travel(10)->minutes();
        OnlinePayments::run();
        $this->assertSame([1, 1, 0], [ServiceBillPayment::query()->where('method', 'online')->count(), PaymentHold::query()->withoutGlobalScope('business')->count(), PaymentRefund::query()->count()]);
        $this->assertStringContainsString('BK7X9', $this->partial($bill));
        $this->press($bill)->assertRedirect()->assertSessionHas('success', __('service_online.already'));
        $this->assertSame(1, OnlinePayment::query()->count());
    }

    public function test_off_without_the_switch_a_gateway_or_a_sum_the_company_takes(): void
    {
        $bill = $this->bill();
        $this->asBuyer();
        $this->rules(['online_on' => 0]);
        $this->assertSame([false, ''], [BillOnline::can($bill), trim($this->partial($bill))]);
        $this->press($bill)->assertSessionHasErrors('online');
        $this->rules(['online_on' => 1]);
        $this->press($bill, 'bkash')->assertSessionHasErrors('online');
        $this->press($bill, 'crypto')->assertSessionHasErrors('gateway');
        $this->gateway('test', ['min_paisa' => 60000]);
        $this->assertFalse(BillOnline::can($bill));
        $this->gateway('test', ['min_paisa' => 0, 'max_paisa' => 40000]);
        $this->assertFalse(BillOnline::can($bill));
        // HisabDali's own fees by this gateway are something else: here a seller gets the money.
        $this->gateway('test', ['enabled' => false, 'fees_enabled' => true, 'max_paisa' => 0]);
        $this->assertFalse(BillOnline::can($bill));
        $this->press($bill)->assertSessionHasErrors('online');
        $this->assertSame(0, OnlinePayment::query()->count());
    }

    public function test_only_the_buyer_of_this_booking(): void
    {
        $bill = $this->bill();
        $this->press($bill)->assertRedirect(route('login'));
        $this->asBuyer(User::factory()->create());
        $this->press($bill)->assertNotFound();
        $this->asProvider();
        $this->press($bill)->assertNotFound();
        $this->asBuyer();
        $this->press($bill, 'test', ['kind' => 'cancel'])->assertNotFound();
        $this->assertSame(0, OnlinePayment::query()->count());
    }

    public function test_paid_by_hand_meanwhile_goes_back_whole(): void
    {
        $bill = $this->bill();
        $this->asBuyer();
        $this->press($bill)->assertRedirect();
        Bills::take($bill, 'cash', 50000, null, (string) Str::uuid(), null);
        $payment = $this->pays($this->last());
        $refund = PaymentRefund::query()->sole();
        $this->assertSame(['paid', 'double', 50000, 50000, null], [$payment->state, $refund->reason, $refund->amount_paisa, $bill->refresh()->paid_paisa, $this->hold($bill)]);
        $this->assertStringContainsString(__('service_online.reasons.double'), $this->partial($bill));
        $this->assertSame(1, DB::table('notifications')->where('user_id', $this->buyer->id)->where('channel', 'in_app')->where('title', 'like', '%৳৫০০.০০ ফেরত পাবেন%')->count());

        // A part by hand: less is left than was paid, all of it goes back and the bill stays open.
        $other = $this->bill([], ['slot' => '14-16']);
        $this->asBuyer();
        $this->press($other)->assertRedirect();
        $second = $this->last();
        Bills::take($other, 'cash', 20000, null, (string) Str::uuid(), null);
        $this->pays($second);
        $this->assertSame([30000, 50000], [$other->refresh()->left(), (int) $second->refunds()->sole()->amount_paisa]);
        $this->assertTrue(BillOnline::can($other));

        // Let off.
        $third = $this->bill([], ['slot' => '16-18']);
        $this->asBuyer();
        $this->press($third)->assertRedirect();
        $last = $this->last();
        Bills::letOff($third, 50000, 'কাজ ঠিক হয়নি', null);
        $this->pays($last);
        $this->assertSame('late', $last->refunds()->sole()->reason);
        $this->signInAdmin(['super']);
        $this->get(route('admin.online_payments.refunds'))->assertOk()->assertSee(__('service_online.reasons.late'))->assertSee($third->number);
        $this->get(route('admin.online_payments.show', $last->number))->assertOk()->assertSee($third->number)->assertSee(__('online_payment.purposes.service_bill'));
    }

    public function test_two_tries_count_once(): void
    {
        $bill = $this->bill();
        $this->asBuyer();
        $this->press($bill)->assertRedirect();
        $first = $this->last();
        $this->travel(5)->minutes();
        $this->press($bill)->assertRedirect();
        $second = $this->last();
        $this->assertFalse($first->is($second));
        $this->pays($first);
        $this->pays($second);
        $this->assertSame([ServiceBill::PAID, 50000, 1, 'double'], [$bill->refresh()->state, $bill->paid_paisa, PaymentHold::query()->withoutGlobalScope('business')->count(), PaymentRefund::query()->sole()->reason]);
    }

    public function test_the_last_try_is_asked_about_before_a_new_one(): void
    {
        $bill = $this->bill();
        $this->asBuyer();
        $this->press($bill)->assertRedirect();
        // Paid, and the browser never came back.
        TestGateway::say($this->last(), Outcome::PAID);
        $this->travel(5)->minutes();
        $this->press($bill)->assertRedirect()->assertSessionHas('success', __('service_online.already'));
        $this->assertSame([1, ServiceBill::PAID], [OnlinePayment::query()->count(), $bill->refresh()->state]);
    }

    public function test_failed_cancelled_and_never_said(): void
    {
        $bill = $this->bill();
        $this->asBuyer();
        foreach (['failed' => Outcome::FAILED, 'cancelled' => Outcome::CANCELLED] as $word => $state) {
            $this->press($bill)->assertRedirect();
            $this->pays($this->last(), $state);
            $this->assertStringContainsString(__('service_online.'.$word), $this->partial($bill));
            $this->travel(1)->minutes();
        }
        $this->assertSame([ServiceBill::DUE, 0], [$bill->refresh()->state, $bill->paid_paisa]);
        $this->assertTrue(BillOnline::can($bill));
    }

    public function test_another_sum_waits_for_an_admin(): void
    {
        $bill = $this->bill();
        $this->asBuyer();
        $this->press($bill)->assertRedirect();
        $payment = $this->pays($this->last(), paisa: 100);
        $this->assertSame(['review', 0], [$payment->state, $bill->refresh()->paid_paisa]);
        $this->assertFalse(BillOnline::can($bill));
        $this->assertStringContainsString(__('service_online.review'), $this->partial($bill));
        $this->assertStringContainsString(__('service_online.panel.review'), $this->partial($bill, 'online_money'));
        $this->press($bill)->assertSessionHasErrors('online');
        $this->signInAdmin(['super']);
        $this->get(route('admin.online_payments.show', $payment->number))->assertOk()->assertSee($bill->number);
        $this->post(route('admin.online_payments.decide', $payment->number), ['decision' => 'not_paid', 'note' => 'টাকা মেলেনি'])->assertSessionHas('success');
        $this->assertSame([100, 'refused'], [PaymentRefund::query()->sole()->amount_paisa, PaymentRefund::query()->sole()->reason]);
        $this->assertTrue(BillOnline::can($bill->refresh()));
    }

    public function test_an_admin_accepts_one_with_a_warning(): void
    {
        $bill = $this->bill();
        $this->asBuyer();
        $this->press($bill)->assertRedirect();
        $payment = $this->pays($this->last(), Outcome::RISKY);
        $this->assertSame('review', $payment->state);
        $this->signInAdmin(['super']);
        $this->post(route('admin.online_payments.decide', $payment->number), ['decision' => 'paid', 'note' => 'মিলিয়ে দেখেছি'])->assertSessionHas('success');
        $this->assertSame([ServiceBill::PAID, 50000], [$bill->refresh()->state, $this->hold($bill)->amount_paisa]);
    }

    public function test_the_charge_of_a_late_cancel_is_paid_the_same_way(): void
    {
        $b = $this->booking();
        $b->forceFill(['state' => ServiceBooking::CANCELLED, 'closed_at' => now()])->save();
        $bill = DB::transaction(fn () => Bills::cancelled($b, 10000))->refresh();
        $this->asBuyer();
        $this->press($bill)->assertSessionHasNoErrors()->assertRedirect();
        $this->pays($this->last());
        $this->assertSame([ServiceBill::PAID, 10000], [$bill->refresh()->state, $this->hold($bill)->amount_paisa]);
    }

    public function test_every_word_is_there_in_both_languages(): void
    {
        $bn = require app_path('Modules/ServiceBills/lang/bn/service_online.php');
        $en = require app_path('Modules/ServiceBills/lang/en/service_online.php');
        $this->assertSame(array_keys(Arr::dot($bn)), array_keys(Arr::dot($en)));
        $bill = $this->paidBill();
        app()->setLocale('en');
        foreach (['pay_online', 'online_money'] as $name) {
            $this->assertStringNotContainsString('service_online.', $this->partial($bill, $name));
        }
        $this->asBuyer()->withSession(['locale' => 'en'])->get(route('services.booking', $bill->booking->number))->assertOk()->assertDontSee('service_online.')->assertDontSee('service_bill.');
    }
}
