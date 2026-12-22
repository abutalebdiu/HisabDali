<?php

namespace App\Modules\OnlinePayments\Tests;

use App\Models\Voucher;
use App\Modules\Notifications\Models\Notification;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Models\ShopOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M18.03 A buyer pays online: the whole way, too late, twice, another sum, and who sees what when. Added by hand (batch 15). */
class OnlinePaymentFlowTest extends TestCase
{
    use OnlinePaymentTestSetup, RefreshDatabase;

    private function told(string $type): int
    {
        return Notification::query()->withoutGlobalScopes()->where('user_id', $this->ownerId)->where('type', $type)->where('channel', 'in_app')->count();
    }

    public function test_the_whole_way_from_the_checkout_to_the_sellers_books(): void
    {
        $this->visitor();
        $this->add('৫');
        $this->get(route('shop.checkout'))->assertOk()->assertSee(__('site.checkout.payments.test.title'))->assertSee(__('site.checkout.payments.cod.title'))->assertDontSee('value="bkash"', false);
        $this->post(route('shop.checkout.store'), $this->form(600, ['payment' => 'test']))->assertSessionHasNoErrors()->assertRedirect(route('shop.pay.test', $this->last()->id));

        // Ordered and kept, but the seller knows nothing of it.
        $payment = $this->last();
        $order = $payment->shopOrder;
        $part = $this->part($payment);
        $this->assertSame([OnlinePayment::WAITING, 60000, SellerOrder::UNPAID, SellerOrder::DUE, 'unpaid', [100, 5]], [$payment->state, $payment->amount_paisa, $part->state, $part->payment_state, $order->status(), $this->stock()]);
        $this->assertSame(0, $this->told('order.new'));
        $this->get(route('shop.order', $order->number))->assertOk()->assertSee(__('online_payment.buyer.title'))->assertSee(route('shop.order.pay', $order->number), false)->assertSee('৳৬০০');
        $this->asSeller();
        $this->get(route('panel.seller_orders.index', ['status' => 'all']))->assertOk()->assertDontSee($part->number);
        $this->get(route('panel.seller_orders.show', $part))->assertNotFound();
        $this->get(route('panel.seller_dashboard.index'))->assertOk();

        // The pretend page; the buyer pays and comes back.
        $this->visitor();
        $this->withSession(['shop_orders' => [$order->number]]);
        $this->get(route('shop.pay.test', $payment->id))->assertOk()->assertSee('৳৬০০')->assertSee(__('online_payment.test.text'));
        $this->post(route('shop.pay.test.say', $payment->id), ['say' => 'paid'])->assertRedirect(route('shop.pay.back', $payment->id));
        $this->get(route('shop.pay.back', $payment->id))->assertStatus(303)->assertRedirect(route('shop.order', $order->number));

        $part->refresh();
        $payment->refresh();
        $this->assertSame([OnlinePayment::PAID, SellerOrder::NEW, SellerOrder::PAID, null], [$payment->state, $part->state, $part->payment_state, $part->pay_by]);
        $this->assertNotNull($part->answer_by);
        $this->assertSame([PaymentHold::HELD, 60000], [$this->hold($part)->state, $this->hold($part)->left()]);
        $this->assertSame(1, $this->told('order.new'));

        // However often it is said again, it happened once.
        $this->get(route('shop.pay.back', $payment->id))->assertRedirect();
        OnlinePayments::run();
        $this->assertSame([1, 1, 1], [PaymentHold::query()->withoutGlobalScopes()->count(), $this->told('order.new'), OnlinePayment::query()->count()]);

        // The seller sends it; nobody asks for money at the door.
        $this->asSeller();
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('seller_order.pay.test'))->assertDontSee(__('seller_order.cod_note'));
        foreach (['accept', 'pack'] as $step) {
            $this->post(route('panel.seller_orders.'.$step, $part))->assertSessionHas('success');
        }
        $this->get(route('panel.seller_orders.slip', $part))->assertOk()->assertSee(__('seller_order.slip.nothing'))->assertDontSee(__('seller_order.slip.collect'));
        $this->post(route('panel.seller_orders.hand_over', $part), ['carrier_kind' => 'own'])->assertSessionHas('success');
        $this->get(route('panel.seller_round.index'))->assertOk()->assertSee(__('online_payment.seller.delivered'))->assertDontSee('name="account_id"', false);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('online_payment.seller.delivered'))->assertDontSee('name="account_id"', false);
        SellerOrders::delivered($this->business, $part->refresh(), null, $this->ownerId);

        // Sold and paid in the books, into an account of its own; no cash.
        $part->refresh();
        $this->assertSame([SellerOrder::DELIVERED, SellerOrder::PAID, 1], [$part->state, $part->payment_state, Voucher::query()->where('voucher_type', 'sale')->count() - ($part->delivery_sale_id ? 1 : 0)]);
        $this->assertSame([60000, 0], [$this->inBooks(Holds::ownAccount($this->business)), $this->inBooks($this->cash)]);
        $this->get(route('panel.seller_orders.show', $part))->assertOk()->assertSee(__('online_payment.hold_states.held'));
        $this->get(route('panel.cod_records.index'))->assertOk();
        $this->assertSame(0, \App\Modules\Cod\Models\CodRecord::query()->count());
    }

    public function test_an_order_not_paid_in_time_is_called_off_and_late_money_goes_back(): void
    {
        $this->visitor();
        $payment = $this->waiting();
        $part = $this->part($payment);
        $this->travel(31)->minutes();
        $this->get(route('shop.order', $payment->shopOrder->number))->assertOk()->assertSee(__('online_payment.buyer.over'));
        $this->post(route('shop.order.pay', $payment->shopOrder->number))->assertSessionHasErrors('order');
        $this->assertSame(1, OnlinePayments::run()['called_off']);
        $part->refresh();
        $this->assertSame([SellerOrder::CANCELLED, 'system', [100, 0], 0], [$part->state, $part->closed_by, $this->stock(), $this->told('order.new')]);

        // The company says a little later that it did come.
        $this->pays($payment);
        $refund = PaymentRefund::query()->sole();
        $this->assertSame([OnlinePayment::PAID, 'late', 60000, PaymentRefund::DUE], [$payment->state, $refund->reason, $refund->amount_paisa, $refund->state]);
        $this->assertSame([SellerOrder::CANCELLED, null], [$part->refresh()->state, $this->hold($part)]);
        $this->get(route('shop.order', $payment->shopOrder->number))->assertOk()->assertSee(__('online_payment.reasons.late'));
        $this->asSeller();
        $this->get(route('panel.seller_orders.index', ['status' => 'all']))->assertOk()->assertDontSee($part->number);
    }

    public function test_money_that_came_while_nobody_returned_is_found_before_the_order_is_called_off(): void
    {
        $this->visitor();
        $payment = $this->waiting();
        TestGateway::say($payment, Outcome::PAID);
        $this->travel(31)->minutes();
        $done = OnlinePayments::run();
        $this->assertSame([1, 0, SellerOrder::NEW], [$done['paid'], $done['called_off'], $this->part($payment)->state]);
    }

    public function test_a_failed_try_can_be_paid_again_and_a_second_payment_goes_back(): void
    {
        $this->visitor();
        $first = $this->pays($this->waiting(), Outcome::FAILED);
        $number = $first->shopOrder->number;
        $this->assertSame(OnlinePayment::FAILED, $first->state);
        $this->get(route('shop.order', $number))->assertOk()->assertSee(__('online_payment.buyer.failed'));

        $this->post(route('shop.order.pay', $number))->assertRedirect(route('shop.pay.test', ($second = $this->last())->id));
        $this->post(route('shop.order.pay', $number))->assertRedirect(route('shop.pay.test', ($third = $this->last())->id));
        $this->assertCount(3, array_unique([$first->number, $second->number, $third->number]));
        $this->pays($second);
        $this->pays($third);
        $this->assertSame([60000, 1], [$this->hold($this->part($second))->left(), PaymentRefund::query()->where('online_payment_id', $third->id)->where('reason', 'double')->where('amount_paisa', 60000)->count()]);

        // Paid: nothing more to pay.
        $this->post(route('shop.order.pay', $number))->assertSessionHasErrors('order');
        $this->pays($fourth = $this->waiting(1), Outcome::CANCELLED);
        $this->get(route('shop.order', $fourth->shopOrder->number))->assertOk()->assertSee(__('online_payment.buyer.cancelled'));
    }

    public function test_another_sum_or_a_warning_or_a_used_number_waits_for_an_admin(): void
    {
        $this->visitor();
        $less = $this->pays($this->waiting(), Outcome::PAID, 50000);
        $risky = $this->pays($this->waiting(1), Outcome::RISKY, null, 'TX900');
        $again = $this->pays($this->waiting(1), Outcome::PAID, null, 'TX900');
        $this->assertSame([[OnlinePayment::REVIEW, 'amount'], [OnlinePayment::REVIEW, 'risk'], [OnlinePayment::REVIEW, 'txn_used']], array_map(fn ($p) => [$p->state, $p->problem], [$less, $risky, $again]));
        $this->assertSame([SellerOrder::UNPAID, 0], [$this->part($less)->state, PaymentHold::query()->withoutGlobalScopes()->count()]);
        $this->get(route('shop.order', $less->shopOrder->number))->assertOk()->assertSee(__('online_payment.buyer.review'))->assertDontSee(route('shop.order.pay', $less->shopOrder->number), false);

        $this->asAdmin();
        $this->get(route('admin.online_payments.index'))->assertOk()->assertSee($less->number)->assertSee($again->number);
        $this->get(route('admin.online_payments.show', $less->number))->assertOk()->assertSee(__('online_payment.problems.amount'))->assertSee('৳৫০০');
        $say = fn (OnlinePayment $p, array $d) => $this->post(route('admin.online_payments.decide', $p->number), $d);
        $say($less, ['decision' => 'paid', 'note' => ''])->assertSessionHasErrors('note');
        $say($less, ['decision' => 'maybe', 'note' => 'দেখেছি সব'])->assertSessionHasErrors('decision');
        $say($less, ['decision' => 'paid', 'note' => 'ঠিকই তো আছে'])->assertSessionHas('error');
        $say($less, ['decision' => 'not_paid', 'note' => '৳১০০ কম এসেছে'])->assertSessionHas('success');
        $say($risky, ['decision' => 'paid', 'note' => 'কোম্পানিকে ফোন করেছি'])->assertSessionHas('success');
        $say($risky, ['decision' => 'paid', 'note' => 'আরেকবার চাপলাম'])->assertSessionHas('error');
        $refund = PaymentRefund::query()->sole();
        $this->assertSame([OnlinePayment::FAILED, 50000, 'refused'], [$less->refresh()->state, $refund->amount_paisa, $refund->reason]);
        $this->assertSame([OnlinePayment::PAID, SellerOrder::NEW], [$risky->refresh()->state, $this->part($risky)->state]);

        $this->asAdmin(['operations']);
        $this->get(route('admin.online_payments.show', $again->number))->assertOk()->assertDontSee('name="decision"', false);
        $say($again, ['decision' => 'paid', 'note' => 'আমি পারি কি'])->assertForbidden();
        $this->asAdmin(['support']);
        $this->get(route('admin.online_payments.index'))->assertForbidden();
    }

    public function test_the_buyer_calls_off_before_and_after_paying(): void
    {
        $this->visitor();
        $payment = $this->waiting();
        $part = $this->part($payment);
        $this->post(route('shop.order.cancel', [$payment->shopOrder->number, $part->number]), ['reason' => 'mind'])->assertSessionHasNoErrors();
        $this->assertSame([SellerOrder::CANCELLED, 0, [100, 0]], [$part->refresh()->state, PaymentRefund::query()->count(), $this->stock()]);
        $this->assertSame(0, $this->told('order.buyer_cancelled'));

        $paid = $this->part($this->pays($this->waiting()));
        $this->post(route('shop.order.cancel', [$paid->shopOrder->number, $paid->number]), ['reason' => 'mind'])->assertSessionHasNoErrors();
        $refund = PaymentRefund::query()->sole();
        $this->assertSame(['called_off', 60000, PaymentHold::CLOSED, 1], [$refund->reason, $refund->amount_paisa, $this->hold($paid)->state, $this->told('order.buyer_cancelled')]);
        $this->assertEqualsWithDelta(72, now()->diffInHours($refund->due_by), 0.1);
        $this->get(route('shop.order', $paid->shopOrder->number))->assertOk()->assertSee(__('online_payment.reasons.called_off'));
    }

    public function test_only_what_is_switched_on_can_be_chosen(): void
    {
        $this->visitor();
        $this->add('1');
        foreach (['bkash', 'card', 'gold'] as $way) {
            $this->post(route('shop.checkout.store'), $this->form(160, ['payment' => $way]))->assertSessionHasErrors('payment');
        }
        $this->gateway('test', ['min_paisa' => 100000]);
        $this->post(route('shop.checkout.store'), $this->form(160, ['payment' => 'test']))->assertSessionHasErrors();
        $this->assertSame(0, ShopOrder::query()->count());

        $this->gateway('test', ['min_paisa' => 0]);
        $this->post(route('shop.checkout.store'), $this->form(160, ['payment' => 'test']))->assertSessionHasNoErrors();
        $payment = $this->last();
        $this->gateway('test', ['enabled' => false]);
        $this->post(route('shop.order.pay', $payment->shopOrder->number))->assertSessionHasErrors('order');
        $this->get(route('shop.pay.test', $payment->id))->assertNotFound();
        $this->app['env'] = 'production';
        $this->gateway('test');
        $this->assertSame([], \App\Modules\OnlinePayments\Support\Gateways::forOrder());
        $this->app['env'] = 'testing';
    }

    public function test_coming_back_needs_no_session_and_ends_none(): void
    {
        $payment = $this->visitor() ?? $this->waiting(1);
        // A company sends the browser back with a POST from its own site.
        $answer = $this->post(route('shop.pay.back', $payment->id), ['status' => 'FAILED'])->assertStatus(303);
        $this->assertSame([], $answer->headers->getCookies());
        $this->post(route('shop.pay.back', (string) \Illuminate\Support\Str::uuid()))->assertNotFound();
        $this->post(route('shop.pay.notify', 'card'), ['tran_id' => $payment->number])->assertOk();
        $this->post('/shop/pay/other/notify')->assertNotFound();

        // Another visitor cannot see the order or pay for it.
        $this->flushSession();
        $this->get(route('shop.order', $payment->shopOrder->number))->assertDontSee('কলেজ রোড');
        $this->post(route('shop.order.pay', $payment->shopOrder->number))->assertNotFound();
    }

    public function test_two_sellers_are_paid_at_once_and_go_their_own_ways(): void
    {
        $this->visitor();
        $payment = $this->waiting(5);
        $this->assertSame(1, count($payment->parts));
        $order = $payment->shopOrder;
        $part = $this->part($payment);
        // The first part was called off while the buyer was paying for it.
        SellerOrders::cancel($this->business, $part, 'আর লাগবে না', null, 'buyer');
        $this->pays($payment);
        $this->assertSame(['late', 'cancelled'], [PaymentRefund::query()->sole()->reason, $order->fresh()->status()]);
    }
}
