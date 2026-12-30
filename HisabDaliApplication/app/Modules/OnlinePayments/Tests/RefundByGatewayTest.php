<?php

namespace App\Modules\OnlinePayments\Tests;

use App\Models\AuditLog;
use App\Modules\Notifications\Models\Notification;
use App\Modules\OnlinePayments\Gateways\PaidBack;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\OnlinePaymentException;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Modules\SellerOrders\Support\SellerOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M18.06 The payment company is asked to send money back: once, and never a second time by itself. Answers are written as the companies' papers show them; no real company is called. Added by hand (batch 16). */
class RefundByGatewayTest extends TestCase
{
    use OnlinePaymentTestSetup, RefreshDatabase;

    /** ৳600 paid and called off by the buyer. */
    private function due(int $kg = 5): PaymentRefund
    {
        $order = $this->paidOrder($kg);
        SellerOrders::cancel($this->business, $order, 'আর লাগবে না', null, 'buyer');

        return PaymentRefund::query()->where('seller_order_id', $order->id)->sole();
    }

    private function push(PaymentRefund $refund, string $what = 'send', array $data = [])
    {
        return $this->post(route('admin.online_payments.refund_'.$what, $refund->id), $data);
    }

    public function test_an_admin_has_the_company_send_it(): void
    {
        $refund = $this->due();
        $this->asAdmin();
        // Off until it is switched on for the gateway: then it is done by hand as before.
        $this->get(route('admin.online_payments.refunds'))->assertOk()->assertSee($refund->payment->number)->assertDontSee(route('admin.online_payments.refund_send', $refund->id));
        $this->push($refund)->assertSessionHas('error');
        $this->assertSame([PaymentRefund::DUE, 0], [$refund->refresh()->state, $refund->tries]);

        $this->gateway('test', ['refunds_by_api' => true]);
        $this->get(route('admin.online_payments.refunds'))->assertOk()->assertSee(route('admin.online_payments.refund_send', $refund->id));
        $this->asAdmin(['operations']);
        $this->push($refund)->assertForbidden();
        $this->asAdmin(['finance']);
        $this->push($refund)->assertSessionHas('success');
        $refund->refresh();
        $this->assertSame([PaymentRefund::DONE, 'gateway', 1, now('Asia/Dhaka')->toDateString()], [$refund->state, $refund->via, $refund->tries, $refund->sent_on->toDateString()]);
        $this->assertStringStartsWith('TR', $refund->reference);
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->whereIn('event', ['platform.online_payment.refund_asked', 'platform.online_payment.refunded'])->count());
        // Not again, by either way.
        $this->push($refund)->assertSessionHas('error');
        $this->push($refund, 'ask')->assertSessionHas('error');
        $this->push($refund, 'not_sent', ['note' => 'যায়নি'])->assertSessionHas('error');
        $this->assertSame(1, $refund->refresh()->tries);
        $this->get(route('admin.online_payments.refunds', ['show' => 'done']))->assertOk()->assertSee($refund->reference);
    }

    public function test_no_answer_stays_asked_and_is_never_sent_again_by_itself(): void
    {
        $refund = $this->due();
        $this->gateway('test', ['refunds_by_api' => true, 'refunds_auto' => true]);
        TestGateway::sayBack('down');
        $this->asAdmin();
        $this->push($refund)->assertSessionHas('info');
        $refund->refresh();
        $this->assertSame([PaymentRefund::SENT, 1, 'gateway_down'], [$refund->state, $refund->tries, $refund->problem]);
        $this->get(route('admin.online_payments.refunds'))->assertOk()->assertSee(route('admin.online_payments.refund_ask', $refund->id))->assertDontSee(route('admin.online_payments.refund_send', $refund->id));
        $this->push($refund)->assertSessionHas('error');

        // The job asks, and does not send.
        TestGateway::sayBack(PaidBack::WAITING);
        $this->assertSame(['asked' => 0, 'sent' => 0, 'done' => 0], Refunds::run());
        $this->travel(2)->hours();
        $this->assertSame(['asked' => 1, 'sent' => 0, 'done' => 0], Refunds::run());
        $this->assertSame([PaymentRefund::SENT, 1, null], [$refund->refresh()->state, $refund->tries, $refund->problem]);
        $this->travel(2)->hours();
        TestGateway::sayBack(PaidBack::DONE);
        $this->assertSame(['asked' => 1, 'sent' => 0, 'done' => 1], Refunds::run());
        $this->assertSame([PaymentRefund::DONE, 1], [$refund->refresh()->state, $refund->tries]);
        $this->assertSame(['asked' => 0, 'sent' => 0, 'done' => 0], Refunds::run());
    }

    public function test_a_no_comes_back_with_the_reason_and_waits_for_a_person(): void
    {
        $refund = $this->due();
        $this->gateway('test', ['refunds_by_api' => true, 'refunds_auto' => true]);
        TestGateway::sayBack(PaidBack::REFUSED);
        $this->assertSame(['asked' => 0, 'sent' => 1, 'done' => 0], Refunds::run());
        $this->assertSame([PaymentRefund::DUE, 'test', 1], [$refund->refresh()->state, $refund->problem, $refund->tries]);
        $this->assertSame(['asked' => 0, 'sent' => 0, 'done' => 0], Refunds::run());

        // Looked at, and tried once more.
        TestGateway::sayBack(PaidBack::WAITING);
        $this->asAdmin();
        $this->push($refund)->assertSessionHas('info');
        $this->push($refund, 'ask')->assertSessionHas('info');
        $this->push($refund, 'not_sent', ['note' => ''])->assertSessionHasErrors('note');
        $this->push($refund, 'not_sent', ['note' => 'কোম্পানির পাতায় নেই'])->assertSessionHas('success');
        $this->assertSame([PaymentRefund::DUE, 'কোম্পানির পাতায় নেই', 2], [$refund->refresh()->state, $refund->problem, $refund->tries]);
        // By hand still works, also for one that was asked for.
        $this->push($refund);
        $this->post(route('admin.online_payments.refunded', $refund->id), ['reference' => 'HAND-১', 'sent_on' => now('Asia/Dhaka')->toDateString()])->assertSessionHas('success');
        $this->assertSame([PaymentRefund::DONE, 'manual'], [$refund->refresh()->state, $refund->via]);
    }

    public function test_never_more_than_came(): void
    {
        $refund = $this->due();
        $this->gateway('test', ['refunds_by_api' => true]);
        $more = Refunds::owe($refund->payment, null, 100, 'double');
        Refunds::send($refund, null);
        try {
            Refunds::send($more, null);
            $this->fail('More than was paid went back.');
        } catch (OnlinePaymentException $e) {
            $this->assertSame('refund_too_much', $e->reason);
        }
        $this->assertSame(PaymentRefund::DUE, $more->refresh()->state);
        $this->assertGreaterThan(0, Notification::query()->withoutGlobalScopes()->count());
    }

    /** A paid payment at another company, made of one of the pretend gateway. */
    private function at(string $gateway, string $ref, string $txn): PaymentRefund
    {
        $refund = $this->due();
        DB::table('online_payments')->where('id', $refund->online_payment_id)->update(['gateway' => $gateway, 'gateway_ref' => $ref, 'txn_id' => $txn]);

        return $refund->refresh();
    }

    public function test_bkash(): void
    {
        $refund = $this->at('bkash', 'TR0011', 'AK47BK01');
        $this->gateway('bkash', ['credentials' => ['app_key' => 'AK', 'app_secret' => 'AS', 'username' => 'US', 'password' => 'PW'], 'refunds_by_api' => true]);
        $answer = ['statusCode' => '2071', 'statusMessage' => 'Refund not possible'];
        Http::fake(function (Request $r) use (&$answer) {
            return str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), '/token/grant') ? Http::response(['statusCode' => '0000', 'id_token' => 'TOKEN', 'expires_in' => 3600]) : ($answer === null ? Http::response('oops', 500) : Http::response($answer));
        });
        $this->assertSame([PaymentRefund::DUE, 'Refund not possible'], [($row = Refunds::send($refund, null))->state, $row->problem]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/tokenized/checkout/payment/refund') && $r['paymentID'] === 'TR0011' && $r['trxID'] === 'AK47BK01' && (string) $r['amount'] === '600.00' && $r->hasHeader('X-APP-Key', 'AK'));

        // The server breaks: nobody knows, so it is asked about.
        $answer = null;
        $this->assertSame(PaymentRefund::SENT, Refunds::send($refund, null)->state);
        $answer = ['statusCode' => '0000', 'refundTrxID' => 'RF9', 'transactionStatus' => 'Completed', 'amount' => '100.00'];
        $this->assertSame(PaymentRefund::SENT, Refunds::check($refund->refresh())->state, 'Another sum is another refund.');
        $answer['amount'] = '600.00';
        $this->assertSame([PaymentRefund::DONE, 'RF9'], [($row = Refunds::check($refund->refresh()))->state, $row->reference]);

        $second = $this->at('bkash', 'TR0012', 'AK47BK02');
        $answer = ['statusCode' => '0000', 'refundTrxID' => 'RF10', 'transactionStatus' => 'Completed', 'amount' => '600.00'];
        $this->assertSame([PaymentRefund::DONE, 'RF10', 'gateway'], [($row = Refunds::send($second, null))->state, $row->reference, $row->via]);
    }

    public function test_card(): void
    {
        $refund = $this->at('card', 'SESS1', 'BANK77');
        $this->gateway('card', ['credentials' => ['store_id' => 'hisab', 'store_password' => 'pw'], 'refunds_by_api' => true]);
        $answer = ['APIConnect' => 'DONE', 'status' => 'processing', 'refund_ref_id' => 'SSL55'];
        Http::fake(function (Request $r) use (&$answer) {
            return Http::response($answer);
        });
        $this->assertSame([PaymentRefund::SENT, 'SSL55'], [($row = Refunds::send($refund, null))->state, $row->gateway_ref]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'bank_tran_id=BANK77') && str_contains($r->url(), 'refund_amount=600.00'));
        $answer['status'] = 'refunded';
        $this->assertSame([PaymentRefund::DONE, 'SSL55'], [($row = Refunds::check($refund->refresh()))->state, $row->reference]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'refund_ref_id=SSL55'));

        $second = $this->at('card', 'SESS2', 'BANK78');
        $answer = ['APIConnect' => 'DONE', 'status' => 'failed', 'errorReason' => 'Balance is low'];
        $this->assertSame([PaymentRefund::DUE, 'Balance is low'], [($row = Refunds::send($second, null))->state, $row->problem]);
    }

    public function test_the_gateway_page_keeps_the_new_choices(): void
    {
        $this->asAdmin();
        $form = ['sandbox' => '1', 'agreement_no' => 'HD/BK/1', 'agreement_on' => '2026-12-01', 'holds_money' => '1', 'min_taka' => '১০', 'max_taka' => '৫০০০০', 'fee_percent' => '১.৫', 'enabled' => '0', 'change_reason' => 'চুক্তি হয়েছে',
            'keys' => ['app_key' => 'AK', 'app_secret' => 'AS', 'username' => 'US', 'password' => 'PW']];
        $to = route('admin.payment_gateways.update', 'bkash');
        // By itself means nothing without asking at all.
        $this->put($to, $form + ['refunds_auto' => '1'])->assertSessionHasNoErrors();
        $row = PaymentGateway::query()->where('key', 'bkash')->sole();
        $this->assertSame([false, false, 'provider', false], [$row->refunds_by_api, $row->refunds_auto, $row->settle_mode, $row->fees_enabled]);
        $this->put($to, $form + ['refunds_auto' => '1', 'refunds_by_api' => '1', 'fees_enabled' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([true, true, true], [$row->refresh()->refunds_by_api, $row->refunds_auto, $row->fees_enabled]);
        // HisabDali sends the money itself only with a written legal answer.
        $own = ['settle_mode' => 'platform', 'holds_money' => '0', 'enabled' => '1'];
        $this->put($to, $own + $form)->assertSessionHasErrors('enabled');
        $this->put($to, $own + ['legal_no' => 'BB/PSD/12', 'legal_on' => now('Asia/Dhaka')->toDateString()] + $form)->assertSessionHasNoErrors();
        $this->assertSame(['platform', true, 'BB/PSD/12'], [$row->refresh()->settle_mode, $row->enabled, $row->legal_no]);
        $this->get(route('admin.payment_gateways.edit', 'bkash'))->assertOk()->assertSee('BB/PSD/12');
        $this->assertSame(0, OnlinePayment::query()->count());
    }

    /** Batch 50: Nagad has no public way for refunds, so they are made by hand on its own page, and ours says what to look for there. */
    public function test_nagad_is_paid_back_by_hand(): void
    {
        $refund = $this->due();
        // Rows as an older version or a form made by hand could have left them.
        $this->gateway('nagad', ['refunds_by_api' => true, 'refunds_auto' => true]);
        $payment = $refund->payment;
        $payment->forceFill(['gateway' => 'nagad', 'gateway_ref' => 'NREF1'])->save();
        $refund->refresh();
        $this->assertFalse(Refunds::byGateway($payment));
        $this->asAdmin();
        $this->get(route('admin.online_payments.refunds'))->assertOk()->assertDontSee(route('admin.online_payments.refund_send', $refund->id), false)
            ->assertSee('Nagad-এর টাকা সবসময়')->assertSee('ঠিক এই টাকাটা ফেরত দিন')->assertSee((string) $payment->txn_id)->assertSee('>'.str_replace('-', '', $payment->number).'<', false)->assertSee('>600.00<', false);
        $this->push($refund)->assertSessionHas('error', __('online_payment.errors.refund_by_hand'));
        Refunds::run();
        $this->assertSame(PaymentRefund::DUE, $refund->refresh()->state);
        $this->post(route('admin.online_payments.refunded', $refund->id), ['reference' => '', 'sent_on' => now('Asia/Dhaka')->toDateString()])->assertSessionHasErrors('reference');
        $this->post(route('admin.online_payments.refunded', $refund->id), ['reference' => 'NGR778899', 'sent_on' => now('Asia/Dhaka')->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame([PaymentRefund::DONE, 'NGR778899', 'manual'], [$refund->refresh()->state, $refund->reference, $refund->via]);

        // The switch is not on the page of Nagad and cannot be put on by a form made by hand.
        $this->get(route('admin.payment_gateways.edit', 'nagad'))->assertOk()->assertDontSee('name="refunds_by_api"', false)->assertSee('merchant পাতা থেকে হাতে পাঠান');
        $this->put(route('admin.payment_gateways.update', 'nagad'), ['sandbox' => '1', 'agreement_no' => 'HD/NG/1', 'agreement_on' => '2026-12-01', 'holds_money' => '1', 'min_taka' => '10', 'max_taka' => '0', 'fee_percent' => '1', 'enabled' => '0', 'change_reason' => 'দেখে নেওয়া', 'refunds_by_api' => '1', 'refunds_auto' => '1'])->assertSessionHasNoErrors();
        $row = PaymentGateway::query()->where('key', 'nagad')->sole();
        $this->assertSame([false, false], [$row->refunds_by_api, $row->refunds_auto]);

        foreach (['admin.online_payments.refunds' => [], 'admin.payment_gateways.edit' => ['nagad']] as $name => $with) {
            $this->withSession(['locale' => 'en'])->get(route($name, $with))->assertOk()->assertDontSee('online_payment.')->assertSee('by hand');
        }
    }
}
