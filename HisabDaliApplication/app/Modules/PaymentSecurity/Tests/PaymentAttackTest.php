<?php

namespace App\Modules\PaymentSecurity\Tests;

use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Models\PaymentRefund;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Modules\OnlinePayments\Tests\OnlinePaymentTestSetup;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SmsPacks\Models\SmsPack;
use App\Modules\SmsPurchases\Support\SmsOrders;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M26.09 What a dishonest buyer or a stranger could try on the way to pay:
 * forged words of the browser and of the company, another sum or currency,
 * somebody else's payment, the same word again and again, two at the same
 * time, a stolen link, script in what the company says, forms from another
 * site. No real company is ever called. Added by hand (batch 16).
 */
class PaymentAttackTest extends TestCase
{
    use OnlinePaymentTestSetup, RefreshDatabase;

    /** What bKash's server says when it is asked. @param array<string, mixed>|Closure $said */
    private function bkash(array|Closure $said = []): void
    {
        $this->gateway('bkash', ['credentials' => ['app_key' => 'AK', 'app_secret' => 'AS', 'username' => 'US', 'password' => 'PW']]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn (Request $r) => Http::response(match (true) {
            str_ends_with($r->url(), '/token/grant') => ['id_token' => 'TOKEN', 'expires_in' => 3600],
            str_ends_with($r->url(), '/checkout/create') => ['statusCode' => '0000', 'paymentID' => 'TR-'.$r['merchantInvoiceNumber'], 'bkashURL' => 'https://sandbox.payment.bkash.com/x'],
            default => $said instanceof Closure ? $said($r) : $said + ['statusCode' => '0000', 'transactionStatus' => 'Initiated'],
        }));
    }

    /** @param array<string, mixed>|null $said */
    private function card(?array $said): void
    {
        $this->gateway('card', ['credentials' => ['store_id' => 'hisab01', 'store_password' => 'SPASS']]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn (Request $r) => Http::response(match (true) {
            str_contains($r->url(), '/gwprocess/v4/api.php') => ['status' => 'SUCCESS', 'sessionkey' => 'S'.$r['tran_id'], 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay'],
            str_contains($r->url(), 'validationserverAPI') => $said ?? ['status' => 'INVALID_TRANSACTION'],
            default => ['APIConnect' => 'DONE', 'no_of_trans_found' => 0, 'element' => []],
        }));
    }

    private function nothingHappened(OnlinePayment $payment): void
    {
        $this->assertFalse($payment->refresh()->isPaid());
        $this->assertSame([SellerOrder::UNPAID, 0], [$this->part($payment)->state, PaymentHold::query()->withoutGlobalScopes()->count()]);
    }

    public function test_the_word_of_the_browser_alone_pays_nothing(): void
    {
        $this->bkash();
        $this->visitor();
        $payment = $this->waiting(1, [], 'bkash');
        foreach (['success', 'completed', 'paid', 'VALID'] as $word) {
            $this->get(route('shop.pay.back', $payment->id).'?status='.$word.'&paymentID='.$payment->gateway_ref.'&trxID=FAKE1&amount=160.00')->assertStatus(303);
            $this->nothingHappened($payment);
        }
        // Things that are no text at all.
        $this->post(route('shop.pay.back', $payment->id), ['status' => ['success'], 'val_id' => ['a' => ['b']], 'paymentID' => ['x']])->assertStatus(303);
        $this->nothingHappened($payment);
    }

    public function test_a_forged_notice_of_the_company_pays_nothing(): void
    {
        $this->card(null);
        $this->visitor();
        $payment = $this->waiting(1, [], 'card');
        $forged = ['tran_id' => $payment->number, 'val_id' => 'FORGED', 'status' => 'VALID', 'amount' => '160.00', 'bank_tran_id' => 'B1', 'verify_sign' => 'x'];
        $this->post(route('shop.pay.notify', 'card'), $forged)->assertOk();
        $this->nothingHappened($payment);
        // The notice of another company, a list in place of a number, a number that is not there.
        foreach (['bkash', 'nagad', 'test'] as $other) {
            $this->post(route('shop.pay.notify', $other), $forged)->assertOk();
        }
        $this->post(route('shop.pay.notify', 'card'), ['tran_id' => [$payment->number]])->assertOk();
        $this->post(route('shop.pay.notify', 'card'), ['tran_id' => "' OR 1=1 --"])->assertOk();
        $this->nothingHappened($payment);
        // A payment of another company cannot be moved through the card company's notice.
        $this->gateway('test');
        $other = $this->waiting(1);
        TestGateway::say($other, Outcome::PAID);
        $this->post(route('shop.pay.notify', 'card'), ['tran_id' => $other->number, 'status' => 'VALID'])->assertOk();
        $this->assertSame(OnlinePayment::WAITING, $other->refresh()->state);
    }

    public function test_the_proof_of_one_payment_does_not_pay_another(): void
    {
        // A real, small payment of their own; its proof is sent with the big one.
        $this->card(['status' => 'VALID', 'tran_id' => 'HP-000000-0001', 'val_id' => 'V1', 'amount' => '160.00', 'currency_type' => 'BDT', 'bank_tran_id' => 'BANK1', 'risk_level' => '0']);
        $this->visitor();
        $payment = $this->waiting(1, [], 'card');
        $this->post(route('shop.pay.notify', 'card'), ['tran_id' => $payment->number, 'val_id' => 'V1', 'status' => 'VALID'])->assertOk();
        $this->post(route('shop.pay.back', $payment->id), ['val_id' => 'V1', 'status' => 'VALID'])->assertStatus(303);
        $this->nothingHappened($payment);

        // bKash names another invoice for this payment: a person looks.
        $this->bkash(['transactionStatus' => 'Completed', 'trxID' => 'AK1', 'amount' => '160.00', 'currency' => 'BDT', 'merchantInvoiceNumber' => 'HP-000000-0001']);
        $second = $this->waiting(1, [], 'bkash');
        $this->get(route('shop.pay.back', $second->id).'?status=success')->assertStatus(303);
        $this->nothingHappened($second);
        $this->assertSame(OnlinePayment::REVIEW, $second->refresh()->state);
    }

    public function test_less_money_another_currency_and_no_sum(): void
    {
        $this->visitor();
        foreach ([['amount' => '1.00'], ['amount' => '159.99'], ['amount' => '16000'], ['currency' => 'USD'], ['amount' => ''], ['amount' => '1e9'], ['amount' => '-160.00'], ['amount' => null]] as $i => $wrong) {
            $this->bkash($wrong + ['transactionStatus' => 'Completed', 'trxID' => 'AK2'.$i, 'amount' => '160.00', 'currency' => 'BDT']);
            $payment = $this->waiting(1, ['mobile' => '0171234560'.$i], 'bkash');
            $this->get(route('shop.pay.back', $payment->id).'?status=success')->assertStatus(303);
            $this->assertSame([OnlinePayment::REVIEW, SellerOrder::UNPAID], [$payment->refresh()->state, $this->part($payment)->state], json_encode($wrong));
            $this->travel(61)->seconds();
        }
        $this->assertSame(0, PaymentHold::query()->withoutGlobalScopes()->count());
    }

    public function test_one_transaction_for_two_orders(): void
    {
        $this->bkash(['transactionStatus' => 'Completed', 'trxID' => 'SAME1', 'amount' => '160.00', 'currency' => 'BDT']);
        $this->visitor();
        $first = $this->waiting(1, [], 'bkash');
        $second = $this->waiting(1, [], 'bkash');
        $this->get(route('shop.pay.back', $first->id).'?status=success');
        $this->get(route('shop.pay.back', $second->id).'?status=success');
        $this->assertSame([OnlinePayment::PAID, OnlinePayment::REVIEW, 'txn_used'], [$first->refresh()->state, $second->refresh()->state, $second->problem]);
        $this->assertSame(1, PaymentHold::query()->withoutGlobalScopes()->count());

        // Typed by hand for SMS, before it comes for an order: a person looks at the order.
        $this->bkash(['transactionStatus' => 'Completed', 'trxID' => 'HAND9ABC12', 'amount' => '160.00', 'currency' => 'BDT']);
        $pack = new SmsPack(['name_bn' => 'ছোট', 'name_en' => 'Small', 'sms_count' => 10, 'valid_days' => 0, 'sort' => 0]);
        $pack->forceFill(['price_paisa' => 16000, 'status' => SmsPack::ACTIVE])->save();
        SmsOrders::claim(SmsOrders::place($this->business, $pack, 1, $this->ownerId), ['method' => 'bkash', 'sender_account' => '+8801711000001', 'txn_id' => 'HAND9ABC12', 'amount_paid_paisa' => 16000, 'paid_on' => now()->toDateString()], null, $this->ownerId);
        $third = $this->waiting(1, [], 'bkash');
        $this->get(route('shop.pay.back', $third->id).'?status=success');
        $this->assertSame([OnlinePayment::REVIEW, 'txn_used', SellerOrder::UNPAID], [$third->refresh()->state, $third->problem, $this->part($third)->state]);
    }

    public function test_the_same_word_again_and_two_at_the_same_time(): void
    {
        $this->visitor();
        $payment = null;
        $inside = 0;
        // While the first still waits for bKash's answer the notice, the job and a second tab have already finished.
        $this->bkash(function () use (&$payment, &$inside) {
            if ($payment !== null && $inside++ < 2) {
                OnlinePayments::settle($payment->fresh(), [], 'check');
            }

            return ['statusCode' => '0000', 'transactionStatus' => 'Completed', 'trxID' => 'AK77', 'amount' => '160.00', 'currency' => 'BDT'];
        });
        $payment = $this->waiting(1, [], 'bkash');
        $this->get(route('shop.pay.back', $payment->id).'?status=success')->assertStatus(303);
        foreach (range(1, 3) as $n) {
            $this->get(route('shop.pay.back', $payment->id).'?status=success')->assertStatus(303);
        }
        OnlinePayments::run();
        $this->assertGreaterThan(1, $inside);
        $this->assertSame([OnlinePayment::PAID, SellerOrder::NEW, 1, 0], [$payment->refresh()->state, $this->part($payment)->state, PaymentHold::query()->withoutGlobalScopes()->count(), PaymentRefund::query()->count()]);
        // A later "cancelled" takes nothing back.
        $this->get(route('shop.pay.back', $payment->id).'?status=cancel&left=1')->assertStatus(303);
        $this->assertTrue($payment->refresh()->isPaid());
    }

    public function test_a_false_cancelled_does_not_hide_money(): void
    {
        $this->bkash();
        $this->visitor();
        $payment = $this->waiting(1, [], 'bkash');
        $this->get(route('shop.pay.back', $payment->id).'?status=cancel')->assertStatus(303);
        $this->assertSame(OnlinePayment::CANCELLED, $payment->refresh()->state);
        // The buyer pays in the other tab and does not come back: the job asks once more, and not for ever.
        $this->bkash(['transactionStatus' => 'Completed', 'trxID' => 'AK88', 'amount' => '160.00', 'currency' => 'BDT']);
        $this->travel(10)->minutes();
        $this->assertSame(0, OnlinePayments::run()['asked']);
        $this->travel(21)->minutes();
        $this->assertSame(1, OnlinePayments::run()['asked']);
        // Too late for this order (called off after half an hour), so it goes back to the buyer.
        $this->assertTrue($payment->refresh()->isPaid() || PaymentRefund::query()->exists());

        $this->bkash();
        $second = $this->waiting(1, [], 'bkash');
        $this->get(route('shop.pay.back', $second->id).'?status=cancel');
        $this->travel(31)->minutes();
        $this->assertSame([1, 0], [OnlinePayments::run()['asked'], OnlinePayments::run()['asked']]);
    }

    public function test_a_stolen_link_shows_a_stranger_nothing(): void
    {
        $this->visitor();
        $payment = $this->waiting(1);
        $this->flushSession();
        $this->flushHeaders();
        $answer = $this->get(route('shop.pay.back', $payment->id))->assertStatus(303);
        $this->assertStringNotContainsString('01712345678', $answer->getContent());
        $this->get($answer->headers->get('Location'))->assertDontSee('কলেজ রোড')->assertDontSee('করিম মিয়া')->assertDontSee('01712345678')->assertDontSee($payment->pay_url);
        $this->post(route('shop.order.pay', $payment->shopOrder->number))->assertNotFound();
        // An address made up by somebody leads nowhere but to our own pages.
        $to = $this->get(route('shop.pay.back', $payment->id).'?next=https://evil.example&url=//evil.example')->headers->get('Location');
        $this->assertStringStartsWith(url('/'), $to);
    }

    public function test_script_in_what_the_company_says_stays_text(): void
    {
        $script = '<script>alert(1)</script>';
        $this->bkash(['transactionStatus' => 'Completed', 'trxID' => $script, 'amount' => '1.00', 'currency' => 'BDT', 'statusMessage' => $script]);
        $this->visitor();
        $payment = $this->waiting(1, [], 'bkash');
        $this->get(route('shop.pay.back', $payment->id).'?status=success');
        $this->get(route('shop.order', $payment->shopOrder->number))->assertOk()->assertDontSee($script, false);
        $this->asAdmin();
        foreach ([route('admin.online_payments.show', $payment->number), route('admin.online_payments.index', ['show' => 'review']), route('admin.online_payments.index', ['q' => $script])] as $url) {
            $this->get($url)->assertOk()->assertDontSee($script, false);
        }
    }

    public function test_keys_never_leave(): void
    {
        $this->card(null);
        $this->visitor();
        $payment = $this->waiting(1, [], 'card');
        $this->post(route('shop.pay.back', $payment->id), ['status' => 'FAILED']);
        $this->assertStringNotContainsString('SPASS', $payment->events()->get()->toJson().$payment->refresh()->toJson().$payment->pay_url);
        $this->assertStringNotContainsString('SPASS', PaymentGateway::query()->get()->toJson());
    }

    public function test_our_own_forms_want_their_token_and_only_the_companys_calls_do_not(): void
    {
        $this->visitor();
        $payment = $this->waiting(1);
        // Tests are let through without the token; the real server is not.
        $this->app['env'] = 'production';
        $this->post(route('shop.order.pay', $payment->shopOrder->number))->assertStatus(419);
        $this->post(route('panel.sms_purchases.online', (string) Str::uuid()), ['gateway' => 'bkash'])->assertStatus(419);
        $this->post(route('admin.online_payments.decide', $payment->number), ['decision' => 'paid'])->assertStatus(419);
        $this->post(route('admin.payment_security.run'))->assertStatus(419);
        $this->post(route('shop.pay.notify', 'card'), ['tran_id' => 'X'])->assertOk();
        // And the pretend company does not exist there.
        $this->get(route('shop.pay.test', $payment->id))->assertNotFound();
        $this->app['env'] = 'testing';
    }

    public function test_a_company_that_sends_the_buyer_to_an_unsafe_address_is_refused(): void
    {
        $this->gateway('bkash', ['credentials' => ['app_key' => 'AK', 'app_secret' => 'AS', 'username' => 'US', 'password' => 'PW']]);
        Http::swap(new Factory);
        Http::fake(fn (Request $r) => Http::response(str_ends_with($r->url(), '/token/grant') ? ['id_token' => 'T'] : ['statusCode' => '0000', 'paymentID' => 'TR1', 'bkashURL' => 'javascript:alert(1)']));
        $this->visitor();
        $this->add('1');
        $this->post(route('shop.checkout.store'), $this->form(160, ['payment' => 'bkash']))->assertSessionHasErrors(['order' => __('online_payment.errors.gateway_refused')]);
        $this->assertNull($this->last()->pay_url);
    }

    public function test_many_tries_are_braked(): void
    {
        $id = (string) Str::uuid();
        $codes = array_map(fn () => $this->get(route('shop.pay.back', $id))->getStatusCode(), range(1, 61));
        $this->assertSame([404, 429], [$codes[0], $codes[60]]);
    }
}
