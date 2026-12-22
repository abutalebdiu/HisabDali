<?php

namespace App\Modules\PlatformPay\Tests;

use App\Modules\AiCredits\Models\AiCreditOrder;
use App\Modules\AiCredits\Models\AiCreditPayment;
use App\Modules\AiCredits\Support\AiCreditOrders;
use App\Modules\AiCredits\Support\AiCreditWallet;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Models\InvoicePayment;
use App\Modules\Billing\Support\InvoicePayments;
use App\Modules\Billing\Support\PlatformInvoices;
use App\Modules\Billing\Support\Subscriptions;
use App\Modules\Notifications\Models\Notification;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Purposes\Purposes;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\SmsPurchases\Models\PaymentClaim;
use App\Modules\SmsPurchases\Models\SmsOrder;
use App\Modules\SmsPurchases\Support\SmsOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M32.05 The fee invoice, an SMS order and an AI credit order paid online: what was bought is there at once and once; money with no use goes back; what was sent by hand for the same bill; who may pay. Added by hand (batch 16). */
class PayOwnBillsTest extends TestCase
{
    use PlatformPayTestSetup, RefreshDatabase;

    public function test_a_limited_business_pays_its_invoice_and_works_again_at_once(): void
    {
        $invoice = $this->invoice();
        $this->assertTrue(Subscriptions::limited($this->business));
        $page = route('panel.subscription.invoices.show', $invoice);
        $this->get($page)->assertOk()->assertSee(__('platform_pay.title'))->assertSee('name="gateway"', false)->assertSee('name="txn_id"', false);

        $payment = $this->press('panel.subscription.invoices.online', $invoice->id);
        $this->assertSame(['invoice', $invoice->id, (int) $invoice->total_paisa, OnlinePayment::WAITING, $this->business->id, $this->owner->id],
            [$payment->purpose, $payment->about_id, $payment->amount_paisa, $payment->state, $payment->business_id, $payment->user_id]);
        $this->get($page)->assertOk()->assertSee(__('online_payment.buyer.asking'));

        TestGateway::say($payment, Outcome::PAID, null, 'tx9abc');
        $back = $this->get(route('shop.pay.back', $payment->id))->assertStatus(303)->headers->get('Location');
        $this->assertStringContainsString('/panel/subscription/invoices/'.$invoice->id, $back);
        $this->forget();
        $this->assertTrue($invoice->refresh()->isPaid());
        $this->assertFalse(Subscriptions::limited($this->business));
        $this->assertSame([BusinessSubscription::ACTIVE, '2027-01-31'], [Subscriptions::for($this->business)->status, Subscriptions::for($this->business)->paid_until->toDateString()]);
        $row = InvoicePayment::query()->sole();
        $this->assertSame(['approved', 'test', 'TX9ABC', 'online', $payment->id, (int) $invoice->total_paisa, null], [$row->status, $row->method, $row->txn_id, $row->source, $row->online_payment_id, $row->amount_received_paisa, $row->decided_by]);
        $this->assertSame(1, Notification::query()->where('user_id', $this->owner->id)->where('type', 'billing.invoice_paid')->where('channel', 'in_app')->count());

        // Again and again: nothing more happens.
        $this->comesBack($payment);
        OnlinePayments::settle($payment->refresh(), [], 'notify');
        $this->assertSame([1, 0], [InvoicePayment::query()->count(), PaymentRefund::query()->count()]);
        $this->get($page)->assertOk()->assertDontSee('name="gateway"', false)->assertSee(__('platform_pay.online_way', ['way' => __('invoice_payments.options.method.test')]));
        $this->get(route('panel.subscription.invoices.print', $invoice))->assertOk()->assertSee('TX9ABC');
    }

    public function test_sms_are_in_the_balance_at_once(): void
    {
        $order = $this->smsOrder();
        $before = SmsWallet::balance($this->business);
        $this->get(route('panel.sms_purchases.show', $order))->assertOk()->assertSee(__('platform_pay.title'));
        $payment = $this->press('panel.sms_purchases.online', $order->id);
        $this->get(route('shop.pay.test', $payment->id))->assertOk()->assertSee('৩৮০');
        $payment = $this->comesBack($payment);
        $this->assertSame([OnlinePayment::PAID, SmsOrder::PAID, $before + 1000], [$payment->state, $order->refresh()->status, SmsWallet::balance($this->business)]);
        $this->comesBack($payment);
        $this->assertSame($before + 1000, SmsWallet::balance($this->business));
        $this->get(route('panel.sms_purchases.receipt', $order))->assertOk()->assertSee($payment->txn_id)->assertDontSee('••••');
        $this->get(route('panel.sms_purchases.show', $order))->assertOk();
    }

    public function test_ai_credit_is_there_at_once(): void
    {
        $order = $this->creditOrder();
        $this->get(route('panel.ai_credits.show', $order))->assertOk()->assertSee(__('platform_pay.title'));
        $payment = $this->comesBack($this->press('panel.ai_credits.online', $order->id));
        $this->assertSame([OnlinePayment::PAID, AiCreditOrder::PAID, 100], [$payment->state, $order->refresh()->status, AiCreditWallet::balance($this->business)]);
        $this->comesBack($payment);
        $this->assertSame([100, 1], [AiCreditWallet::balance($this->business), AiCreditPayment::query()->count()]);
        $this->get(route('panel.ai_credits.receipt', $order))->assertOk()->assertSee($payment->txn_id);
        $this->get(route('panel.ai_credits.show', $order))->assertOk();
    }

    public function test_failed_and_called_off_leave_the_bill_open_for_another_try(): void
    {
        $order = $this->smsOrder();
        $page = route('panel.sms_purchases.show', $order);
        $this->comesBack($this->press('panel.sms_purchases.online', $order->id), Outcome::FAILED);
        $this->get($page)->assertOk()->assertSee(__('online_payment.buyer.failed'))->assertSee('name="gateway"', false);
        $this->travel(1)->minutes();
        $this->comesBack($this->press('panel.sms_purchases.online', $order->id), Outcome::CANCELLED);
        $this->get($page)->assertOk()->assertSee(__('online_payment.buyer.cancelled'));
        $this->assertSame([SmsOrder::AWAITING, 0], [$order->refresh()->status, PaymentClaim::query()->count()]);
        $this->travel(1)->minutes();
        $this->comesBack($this->press('panel.sms_purchases.online', $order->id));
        $this->assertTrue($order->refresh()->isPaid());
    }

    public function test_money_after_a_cancel_and_money_twice_go_back(): void
    {
        $order = $this->smsOrder();
        $late = $this->press('panel.sms_purchases.online', $order->id);
        $this->assertTrue(SmsOrders::cancel($order, $this->owner->id));
        $this->comesBack($late);
        $this->assertSame([OnlinePayment::PAID, SmsOrder::CANCELLED, 0], [$late->state, $order->refresh()->status, SmsWallet::balance($this->business)]);
        $refund = PaymentRefund::query()->sole();
        $this->assertSame(['late', 38000, 'due', null], [$refund->reason, $refund->amount_paisa, $refund->state, $refund->seller_order_id]);
        $this->assertSame(1, Notification::query()->where('user_id', $this->owner->id)->where('type', 'billing.payment_rejected')->where('channel', 'in_app')->count());
        $this->get(route('panel.sms_purchases.show', $order))->assertOk()->assertSee(__('platform_pay.back_why.late'));

        // Two tabs, both paid: the first counts.
        $invoice = $this->invoice();
        $first = $this->press('panel.subscription.invoices.online', $invoice->id);
        $this->travel(1)->minutes();
        $second = $this->press('panel.subscription.invoices.online', $invoice->id);
        $this->comesBack($second);
        $this->comesBack($first);
        $this->assertSame([1, 'double'], [InvoicePayment::query()->count(), PaymentRefund::query()->where('online_payment_id', $first->id)->sole()->reason]);
        $this->get(route('panel.subscription.invoices.show', $invoice))->assertOk()->assertSee(__('platform_pay.back_why.double'));
    }

    public function test_an_open_try_that_was_paid_is_found_before_paying_again(): void
    {
        $order = $this->creditOrder();
        $payment = $this->press('panel.ai_credits.online', $order->id);
        TestGateway::say($payment, Outcome::PAID);
        $this->post(route('panel.ai_credits.online', $order), ['gateway' => 'test'])->assertRedirect(route('panel.ai_credits.show', $order))->assertSessionHas('success', __('platform_pay.already'));
        $this->assertSame([1, AiCreditOrder::PAID], [OnlinePayment::query()->count(), $order->refresh()->status]);
        $gone = $this->creditOrder();
        $this->assertTrue(AiCreditOrders::cancel($gone, null));
        $this->post(route('panel.ai_credits.online', $gone), ['gateway' => 'test'])->assertSessionHasErrors(['online' => __('platform_pay.errors.bill_closed')]);
    }

    public function test_details_sent_by_hand_meanwhile_are_closed_and_the_admins_told(): void
    {
        $admin = $this->signInAdmin(['super']);
        $this->asOwner();
        $order = $this->smsOrder();
        $payment = $this->press('panel.sms_purchases.online', $order->id);
        $claim = SmsOrders::claim($order, $this->hand('BK7A2C9X1Q', 38000), null, $this->owner->id);
        // While the details wait nobody is asked to pay online as well.
        $this->get(route('panel.sms_purchases.show', $order))->assertOk()->assertDontSee('name="gateway"', false);
        $this->post(route('panel.sms_purchases.online', $order), ['gateway' => 'test'])->assertSessionHasErrors('online');

        $this->comesBack($payment);
        $this->assertSame([PaymentClaim::REJECTED, SmsOrder::PAID, 1000], [$claim->refresh()->status, $order->refresh()->status, SmsWallet::balance($this->business)]);
        $this->assertStringContainsString($payment->number, $claim->reject_reason);
        $this->assertSame(1, Notification::query()->where('user_id', $admin->id)->where('type', 'payment.for_finance')->where('channel', 'in_app')->count());
        $this->assertFalse(SmsOrders::approve($claim, 38000, false, null, null, null));
        $this->assertSame(1000, SmsWallet::balance($this->business));
    }

    public function test_the_same_money_told_twice_counts_once(): void
    {
        // They paid online, did not come back, and typed the ID as a claim: that very row is approved.
        $order = $this->smsOrder();
        $payment = $this->press('panel.sms_purchases.online', $order->id);
        $payment->forceFill(['gateway' => 'bkash'])->save();
        $this->bkashSays('AK47BK01', '380.00');
        $claim = SmsOrders::claim($order, $this->hand('AK47BK01', 38000), null, $this->owner->id);
        OnlinePayments::settle($payment);
        $this->assertSame([PaymentClaim::APPROVED, $payment->id, 1, 1000], [$claim->refresh()->status, $claim->online_payment_id, PaymentClaim::query()->count(), SmsWallet::balance($this->business)]);

        // An admin was quicker: nothing goes back, nothing is added.
        $order = $this->smsOrder();
        $payment = $this->press('panel.sms_purchases.online', $order->id);
        $payment->forceFill(['gateway' => 'bkash'])->save();
        $this->bkashSays('AK47BK02', '380.00');
        $claim = SmsOrders::claim($order, $this->hand('AK47BK02', 38000), null, $this->owner->id);
        $this->assertTrue(SmsOrders::approve($claim, 38000, false, null, null, null));
        OnlinePayments::settle($payment->refresh());
        $this->assertSame([OnlinePayment::PAID, 0, 2000, $payment->id], [$payment->refresh()->state, PaymentRefund::query()->count(), SmsWallet::balance($this->business), $claim->refresh()->online_payment_id]);
    }

    public function test_one_transaction_id_pays_for_one_thing(): void
    {
        // Typed by hand for the AI credit, then it comes as the money of an SMS order: a person looks.
        $sms = $this->smsOrder();
        $payment = $this->press('panel.sms_purchases.online', $sms->id);
        $payment->forceFill(['gateway' => 'bkash'])->save();
        $this->bkashSays('AK47BK03', '380.00');
        $credit = $this->creditOrder();
        AiCreditOrders::pay($credit, $this->hand('AK47BK03', 10000), null, $this->owner->id);
        OnlinePayments::settle($payment);
        $this->assertSame([OnlinePayment::REVIEW, 'txn_used', SmsOrder::AWAITING], [$payment->refresh()->state, $payment->problem, $sms->refresh()->status]);

        // Meanwhile: not cancelled, not paid again, nothing by hand.
        $this->get(route('panel.sms_purchases.show', $sms))->assertOk()->assertSee(__('platform_pay.review'))->assertDontSee('name="gateway"', false)->assertDontSee('name="txn_id"', false);
        $this->post(route('panel.sms_purchases.online', $sms), ['gateway' => 'test'])->assertSessionHasErrors(['online' => __('platform_pay.errors.in_review')]);
        $this->assertFalse(SmsOrders::cancel($sms, null));
        $this->assertNull(SmsOrders::claim($sms, $this->hand('ZZ99ZZ99ZZ', 38000), null, null));
        $this->travel(30)->days();
        $this->assertSame(0, SmsOrders::cancelStale());

        // The admin accepts it: our own number stands in for the ID.
        OnlinePayments::decide($payment, true, 'দেখা হয়েছে', (string) $this->signInAdmin()->id);
        $this->assertSame([SmsOrder::PAID, 1000, $payment->number], [$sms->refresh()->status, SmsWallet::balance($this->business), PaymentClaim::query()->sole()->txn_id]);

        // The other way round: an ID that came online cannot be typed for another bill, nor approved.
        $this->asOwner();
        $other = $this->smsOrder();
        $paid = $this->comesBack($this->press('panel.sms_purchases.online', $other->id), Outcome::PAID, null, 'BK55AA66CC');
        $this->assertTrue($paid->isPaid());
        $this->assertTrue(SmsOrders::txnUsed('bkash', 'BK55AA66CC'));
        $this->assertTrue(InvoicePayments::txnUsed('nagad', 'BK55AA66CC'));
        $again = $this->creditOrder();
        $row = AiCreditOrders::pay($again, $this->hand('BK55AA66CC', 10000), null, $this->owner->id);
        $this->assertFalse(AiCreditOrders::approve($row, 10000, false, null, null, null));
        $this->signInAdmin();
        $this->patch(route('admin.ai_credit_payments.approve', $row), ['amount_received' => '100'])->assertSessionHasErrors(['txn_id_corrected' => __('platform_pay.errors.txn_online', ['number' => $paid->number])]);
    }

    public function test_another_sum_goes_to_an_admin(): void
    {
        $invoice = $this->invoice();
        $payment = $this->comesBack($this->press('panel.subscription.invoices.online', $invoice->id), Outcome::PAID, 100);
        $this->assertSame([OnlinePayment::REVIEW, true], [$payment->state, $invoice->refresh()->isOpen()]);
        $this->assertFalse(PlatformInvoices::cancel($invoice, 'ভুল', null));
        $this->put(route('panel.subscription.plan'), ['plan' => 'standard']);
        $this->assertTrue($invoice->refresh()->isOpen());
        $this->get(route('panel.subscription.invoices.show', $invoice))->assertOk()->assertSee(__('platform_pay.review'))->assertDontSee('name="txn_id"', false);
        // Not accepted: what came goes back.
        OnlinePayments::decide($payment, false, 'কম এসেছে', null);
        $this->assertSame(['refused', 100], [PaymentRefund::query()->sole()->reason, PaymentRefund::query()->sole()->amount_paisa]);
        $this->assertTrue(PlatformInvoices::cancel($invoice, 'ভুল', null));
    }

    public function test_an_order_is_not_cancelled_as_old_while_somebody_pays(): void
    {
        $sms = $this->smsOrder();
        $credit = $this->creditOrder();
        $this->travel(8)->days();
        $this->press('panel.sms_purchases.online', $sms->id);
        $this->press('panel.ai_credits.online', $credit->id);
        $this->assertSame([0, 0], [SmsOrders::cancelStale(), AiCreditOrders::cancelStale()]);
        OnlinePayment::query()->update(['state' => OnlinePayment::EXPIRED]);
        $this->assertSame([1, 1], [SmsOrders::cancelStale(), AiCreditOrders::cancelStale()]);
    }

    public function test_who_may_pay_and_only_with_a_way_that_is_on(): void
    {
        $sms = $this->smsOrder();
        $credit = $this->creditOrder();
        $invoice = $this->invoice();
        $this->post(route('panel.sms_purchases.online', $sms), ['gateway' => 'bkash'])->assertSessionHasErrors('online');
        $this->post(route('panel.sms_purchases.online', $sms), ['gateway' => 'cod'])->assertSessionHasErrors('gateway');
        $this->post(route('panel.sms_purchases.online', $sms), ['gateway' => 'test', 'amount' => '1'])->assertRedirect();
        $this->assertSame(38000, $this->last()->amount_paisa);
        // Out of the company's limits.
        $this->gateway('test', ['max_paisa' => 1000]);
        $this->get(route('panel.ai_credits.show', $credit))->assertOk()->assertDontSee('name="gateway"', false);
        $this->post(route('panel.ai_credits.online', $credit), ['gateway' => 'test'])->assertSessionHasErrors('online');
        $this->gateway('test');

        // A manager sees the order and no button; another owner sees nothing.
        $this->signInStaff($this->business, 'manager');
        $this->post(route('panel.sms_purchases.online', $sms), ['gateway' => 'test'])->assertForbidden();
        $this->post(route('panel.ai_credits.online', $credit), ['gateway' => 'test'])->assertForbidden();
        $this->post(route('panel.subscription.invoices.online', $invoice), ['gateway' => 'test'])->assertForbidden();
        $this->signInOwner();
        $this->post(route('panel.sms_purchases.online', $sms), ['gateway' => 'test'])->assertNotFound();
        $this->post(route('panel.ai_credits.online', $credit), ['gateway' => 'test'])->assertNotFound();
        $this->post(route('panel.subscription.invoices.online', $invoice), ['gateway' => 'test'])->assertNotFound();
        $this->assertSame(1, OnlinePayment::query()->count());

        // Off: the pages are as before.
        $this->gateway('test', ['fees_enabled' => false]);
        $this->asOwner();
        $this->get(route('panel.subscription.invoices.show', $invoice))->assertOk()->assertDontSee('name="gateway"', false)->assertSee('name="txn_id"', false);
    }

    public function test_the_admin_sees_that_it_was_paid_online(): void
    {
        $sms = $this->smsOrder();
        $credit = $this->creditOrder();
        $invoice = $this->invoice();
        $payments = [$this->comesBack($this->press('panel.sms_purchases.online', $sms->id)), $this->comesBack($this->press('panel.ai_credits.online', $credit->id)), $this->comesBack($this->press('panel.subscription.invoices.online', $invoice->id))];
        $this->signInAdmin();

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            app()->setLocale($locale);
            $online = __('platform_pay.online_way', ['way' => __('invoice_payments.options.method.test')]);

            foreach ([['sms_payments', PaymentClaim::query()->sole()->id], ['ai_credit_payments', AiCreditPayment::query()->sole()->id], ['invoice_payments', InvoicePayment::query()->sole()->id]] as $i => [$name, $id]) {
                $this->get(route('admin.'.$name.'.index', ['show' => 'approved']))->assertOk()->assertSee($online);
                $html = $this->get(route('admin.'.$name.'.show', $id))->assertOk()->assertSee($online)->assertSee(route('admin.online_payments.show', $payments[$i]->number))->assertSee(__('platform_pay.by_company'))->getContent();
                $this->assertDoesNotMatchRegularExpression('/>\s*(platform_pay|online_payment|sms_payments)\.[a-z_.]+/', $html);
            }
            $this->get(route('admin.online_payments.index'))->assertOk();
            $this->get(route('admin.online_payments.show', $payments[2]->number))->assertOk();
            $this->get(route('admin.platform_invoices.show', $invoice))->assertOk()->assertSee($online);
        }
        $this->assertSame([$sms->number, route('admin.sms_payments.show', PaymentClaim::query()->sole()->id)], [$payments[0]->about(), Purposes::of($payments[0])->adminUrl($payments[0])]);
    }

    public function test_every_panel_page_in_english(): void
    {
        $sms = $this->smsOrder();
        $credit = $this->creditOrder();
        $invoice = $this->invoice();
        $this->owner->forceFill(['locale' => 'en'])->save();

        foreach ([1, 2] as $round) {
            foreach ([['panel.sms_purchases.show', $sms], ['panel.ai_credits.show', $credit], ['panel.subscription.invoices.show', $invoice]] as [$route, $bill]) {
                $html = $this->withSession(['locale' => 'en'])->get(route($route, $bill))->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/(platform_pay|online_payment)\.[a-z_.]+/', strip_tags($html));

                if ($round === 1) {
                    $this->assertStringContainsString('Pay online now', $html);
                    $this->comesBack($this->press(str_replace('show', 'online', $route), $bill->id));
                }
            }
        }
    }

    private function bkashSays(string $txn, string $amount): void
    {
        $this->gateway('bkash', ['credentials' => ['app_key' => 'AK', 'app_secret' => 'AS', 'username' => 'US', 'password' => 'PW']]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn ($r) => Http::response(str_ends_with($r->url(), '/token/grant')
            ? ['id_token' => 'T', 'expires_in' => 3600]
            : ['statusCode' => '0000', 'transactionStatus' => 'Completed', 'trxID' => $txn, 'amount' => $amount, 'currency' => 'BDT']));
    }
}
