<?php

namespace App\Modules\OnlinePayments\Tests;

use App\Models\AuditLog;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\OnlinePayments\Support\OnlinePayments;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\Site\ShopFacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M18.03 The admin's gateway pages, and what our side says to bKash, Nagad and SSLCommerz, against answers written as their papers show them. No real company is called. Added by hand (batch 15). */
class GatewayTest extends TestCase
{
    use OnlinePaymentTestSetup, RefreshDatabase;

    private function form2(array $over = []): array
    {
        return $over + ['keys' => ['app_key' => 'AK-1', 'app_secret' => 'very-secret-1', 'username' => 'u', 'password' => 'p-9'], 'sandbox' => '1', 'agreement_no' => 'HD/BK/1', 'agreement_on' => '2026-12-01',
            'holds_money' => '1', 'min_taka' => '১০', 'max_taka' => '৫০০০০', 'fee_percent' => '১.৫', 'seller_pays_fee' => '0', 'enabled' => '0', 'change_reason' => 'চুক্তি হয়েছে'];
    }

    public function test_the_shop_names_an_online_way_only_while_it_is_on(): void
    {
        $this->assertSame(__('site.shop.pay.door'), ShopFacts::pay());

        $row = $this->gateway('bkash', ['credentials' => ['app_key' => 'AK', 'app_secret' => 'AS', 'username' => 'US', 'password' => 'PW']]);
        $this->assertSame(__('site.shop.pay.online', ['ways' => 'bKash']), ShopFacts::pay());

        $row->forceFill(['enabled' => false])->save();
        $this->assertSame(__('site.shop.pay.door'), ShopFacts::pay());
    }

    public function test_a_gateway_is_off_until_everything_is_there_and_keys_are_never_shown(): void
    {
        $this->asAdmin();
        $this->assertSame(['test'], Gateways::forOrder());
        $this->get(route('admin.payment_gateways.index'))->assertOk()->assertSee('bKash')->assertSee(__('online_payment.missing.keys'))->assertSee(__('online_payment.missing.agreement'));
        $to = route('admin.payment_gateways.update', 'bkash');
        $this->get(route('admin.payment_gateways.edit', 'bkash'))->assertOk();
        $this->put($to, $this->form2(['keys' => ['app_key' => 'AK-1'], 'enabled' => '1']))->assertSessionHasErrors('enabled');
        $this->put($to, $this->form2(['agreement_no' => '', 'enabled' => '1']))->assertSessionHasErrors();
        $this->put($to, $this->form2(['holds_money' => '0', 'enabled' => '1']))->assertSessionHasErrors('enabled');
        $this->put($to, $this->form2(['max_taka' => '5']))->assertSessionHasErrors();
        $this->put($to, $this->form2(['change_reason' => '']))->assertSessionHasErrors('change_reason');
        $this->assertSame(0, PaymentGateway::query()->where('key', 'bkash')->count());

        $this->put($to, $this->form2(['enabled' => '1']))->assertSessionHasNoErrors()->assertSessionHas('success');
        $row = PaymentGateway::query()->where('key', 'bkash')->sole();
        $this->assertSame([true, 1000, 5000000, 150, 'very-secret-1'], [$row->enabled, $row->min_paisa, $row->max_paisa, $row->fee_bp, $row->secret('app_secret')]);
        $this->assertSame(['bkash', 'test'], Gateways::forOrder());
        $this->assertSame([['test'], []], [Gateways::forOrder(5000100), Gateways::forOrder(999)]);
        $this->assertStringNotContainsString('very-secret-1', (string) DB::table('payment_gateways')->where('key', 'bkash')->value('credentials'));
        $this->get(route('admin.payment_gateways.edit', 'bkash'))->assertOk()->assertDontSee('very-secret-1')->assertDontSee('AK-1')->assertSee(__('online_payment.gateways.key_there'));

        // An empty field keeps the key; the log says which were typed, not what.
        $this->put($to, $this->form2(['keys' => ['app_key' => 'AK-2', 'app_secret' => ''], 'enabled' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(['AK-2', 'very-secret-1'], [$row->refresh()->secret('app_key'), $row->secret('app_secret')]);
        $logs = AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.payment_gateway.updated')->get();
        $this->assertCount(2, $logs);
        $this->assertStringNotContainsString('very-secret-1', $logs->toJson());
        $this->assertStringNotContainsString('AK-2', $logs->toJson());

        // Test keys cannot be used in the real shop.
        $this->app['env'] = 'production';
        $this->assertSame([[], ['sandbox']], [Gateways::forOrder(), Gateways::missing($row)]);
        $this->app['env'] = 'testing';

        $this->asAdmin(['finance']);
        $this->get(route('admin.payment_gateways.index'))->assertOk();
        $this->get(route('admin.payment_gateways.edit', 'bkash'))->assertForbidden();
        $this->put($to, $this->form2())->assertForbidden();
    }

    private function bkash(): void
    {
        $this->gateway('bkash', ['credentials' => ['app_key' => 'AK', 'app_secret' => 'AS', 'username' => 'US', 'password' => 'PW']]);
    }

    public function test_bkash(): void
    {
        $this->bkash();
        $done = false;
        Http::fake(function (Request $r) use (&$done) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $sale = ['statusCode' => '0000', 'paymentID' => 'TR0011', 'trxID' => 'AK47BK01', 'transactionStatus' => 'Completed', 'amount' => '160.00', 'currency' => 'BDT', 'merchantInvoiceNumber' => $r->data()['paymentID'] ?? ''];
            unset($sale['merchantInvoiceNumber']);

            return Http::response(match (true) {
                str_ends_with($path, '/token/grant') => ['statusCode' => '0000', 'id_token' => 'TOKEN', 'expires_in' => 3600],
                str_ends_with($path, '/checkout/create') => ['statusCode' => '0000', 'paymentID' => 'TR0011', 'bkashURL' => 'https://sandbox.payment.bkash.com/?id=TR0011'],
                str_ends_with($path, '/checkout/execute') && ! $done => ($done = true) ? $sale : [],
                str_ends_with($path, '/checkout/execute') => ['statusCode' => '2062', 'statusMessage' => 'Already completed'],
                str_ends_with($path, '/payment/status') => $done ? $sale : ['statusCode' => '0000', 'transactionStatus' => 'Initiated', 'paymentID' => 'TR0011'],
            });
        });
        $this->visitor();
        $this->add('1');
        $this->get(route('shop.checkout'))->assertOk()->assertSee('value="bkash"', false);
        $this->post(route('shop.checkout.store'), $this->form(160, ['payment' => 'bkash']))->assertRedirect('https://sandbox.payment.bkash.com/?id=TR0011');
        $payment = $this->last();
        $this->assertSame(['TR0011', OnlinePayment::WAITING, true], [$payment->gateway_ref, $payment->state, $payment->sandbox]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/checkout/create') && $r['amount'] === '160.00' && $r['merchantInvoiceNumber'] === $payment->number && $r['intent'] === 'sale'
            && $r->hasHeader('Authorization', 'TOKEN') && $r->hasHeader('X-APP-Key', 'AK') && str_contains($r['callbackURL'], $payment->id));

        // The job asks while nothing happened yet; then the buyer comes back.
        $this->travel(4)->minutes();
        $this->assertSame(['asked' => 1, 'paid' => 0, 'called_off' => 0], OnlinePayments::run());
        $this->get(route('shop.pay.back', $payment->id).'?paymentID=TR0011&status=success')->assertRedirect();
        $this->assertSame([OnlinePayment::PAID, 'AK47BK01', SellerOrder::NEW], [$payment->refresh()->state, $payment->txn_id, $this->part($payment)->state]);
        $kept = $payment->events()->get()->toJson();
        foreach (['TOKEN', '"AS"', '"PW"'] as $secret) {
            $this->assertStringNotContainsString($secret, $kept);
        }
    }

    public function test_a_company_that_does_not_answer_or_says_no(): void
    {
        $this->bkash();
        $down = true;
        Http::fake(function () use (&$down) {
            return $down ? Http::response('oops', 502) : Http::response(['statusCode' => '2001', 'statusMessage' => 'Invalid App Key']);
        });
        $this->visitor();
        $this->add('1');
        // The order is there; the buyer can try again.
        $this->post(route('shop.checkout.store'), $this->form(160, ['payment' => 'bkash']))->assertSessionHasErrors(['order' => __('online_payment.errors.gateway_down')]);
        $payment = $this->last();
        $this->assertSame([OnlinePayment::FAILED, 'gateway_down', SellerOrder::UNPAID], [$payment->state, $payment->problem, $this->part($payment)->state]);
        $down = false;
        $this->post(route('shop.order.pay', $payment->shopOrder->number))->assertSessionHasErrors(['order' => __('online_payment.errors.gateway_refused')]);
        $this->travel(31)->minutes();
        $this->assertSame(1, OnlinePayments::run()['called_off']);
    }

    public function test_no_answer_when_the_time_is_over_waits_a_little(): void
    {
        $this->bkash();
        $down = false;
        Http::fake(function (Request $r) use (&$down) {
            return match (true) {
                $down => Http::failedConnection(),
                str_ends_with($r->url(), '/token/grant') => Http::response(['id_token' => 'TOKEN', 'expires_in' => 3600]),
                default => Http::response(['statusCode' => '0000', 'paymentID' => 'TR1', 'bkashURL' => 'https://sandbox.payment.bkash.com/x']),
            };
        });
        $this->visitor();
        $payment = $this->waiting(1, [], 'bkash');
        $down = true;
        $this->travel(31)->minutes();
        $this->assertSame(0, OnlinePayments::run()['called_off']);
        $this->travel(61)->minutes();
        $this->assertSame([1, SellerOrder::CANCELLED], [OnlinePayments::run()['called_off'], $this->part($payment)->state]);
        $this->travel(25)->hours();
        OnlinePayments::run();
        $this->assertSame(OnlinePayment::EXPIRED, $payment->refresh()->state);
    }

    public function test_cards(): void
    {
        $this->gateway('card', ['credentials' => ['store_id' => 'hisab01', 'store_password' => 'SPASS']]);
        $paid = null;
        Http::fake(function (Request $r) use (&$paid) {
            return Http::response(match (true) {
                str_contains($r->url(), '/gwprocess/v4/api.php') => ['status' => 'SUCCESS', 'sessionkey' => 'SESS1', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/SESS1'],
                str_contains($r->url(), 'validationserverAPI') => $paid ?? ['status' => 'INVALID_TRANSACTION'],
                default => ['APIConnect' => 'DONE', 'no_of_trans_found' => $paid ? 1 : 0, 'element' => $paid ? [$paid] : []],
            });
        });
        $this->visitor();
        $payment = $this->waiting(1, [], 'card');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.php') && $r['tran_id'] === $payment->number && $r['total_amount'] === '160.00' && $r['cus_name'] === $payment->shopOrder->number
            && ! str_contains(json_encode($r->data()), 'কলেজ') && ! str_contains(json_encode($r->data(), JSON_UNESCAPED_UNICODE), 'করিম'));

        // What the browser or a notice says is not enough: the company's server says nothing was paid.
        $this->post(route('shop.pay.back', $payment->id), ['status' => 'VALID', 'val_id' => 'FAKE', 'tran_id' => $payment->number, 'amount' => '160.00'])->assertStatus(303);
        $this->assertSame(OnlinePayment::WAITING, $payment->refresh()->state);
        $this->post(route('shop.pay.notify', 'card'), ['tran_id' => 'HP-000000-0001', 'status' => 'VALID'])->assertOk();

        $paid = ['status' => 'VALID', 'tran_id' => $payment->number, 'val_id' => 'V1', 'amount' => '160.00', 'store_amount' => '156.00', 'currency_type' => 'BDT', 'bank_tran_id' => 'BANK77', 'card_no' => '432149XXXXXX0667', 'risk_level' => '0'];
        $this->post(route('shop.pay.notify', 'card'), ['tran_id' => $payment->number, 'val_id' => 'V1', 'status' => 'VALID'])->assertOk();
        $this->assertSame([OnlinePayment::PAID, 'BANK77', SellerOrder::NEW], [$payment->refresh()->state, $payment->txn_id, $this->part($payment)->state]);
        $this->assertStringNotContainsString('432149', $payment->events()->get()->toJson());

        // A payment the company itself warns about, and one of another order.
        $second = $this->waiting(1, [], 'card');
        $paid = ['tran_id' => $payment->number] + $paid;
        $this->get(route('shop.pay.back', $second->id));
        $this->assertSame(OnlinePayment::WAITING, $second->refresh()->state);
        $paid = array_replace($paid, ['tran_id' => $second->number, 'bank_tran_id' => 'BANK78', 'risk_level' => '1']);
        $this->get(route('shop.pay.back', $second->id));
        $this->assertSame([OnlinePayment::REVIEW, 'risk'], [$second->refresh()->state, $second->problem]);
    }

    public function test_nagad(): void
    {
        $pair = function (): array {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $private);
            $bare = fn (string $pem) => (string) preg_replace('/-----[^-]+-----|\s+/', '', $pem);

            return [$private, openssl_pkey_get_details($key)['key'], $bare($private), $bare(openssl_pkey_get_details($key)['key'])];
        };
        [$ourPrivate, $ourPublic, $ourBare] = $pair();
        [$nagadPrivate, , , $nagadBare] = $pair();
        $this->gateway('nagad', ['credentials' => ['merchant_id' => '683002007104225', 'merchant_number' => '01711111111', 'public_key' => $nagadBare, 'private_key' => $ourBare]]);
        $open = function (Request $r) use ($nagadPrivate, $ourPublic): array {
            openssl_private_decrypt(base64_decode($r['sensitiveData']), $plain, $nagadPrivate, OPENSSL_PKCS1_PADDING);
            $this->assertSame(1, openssl_verify($plain, base64_decode($r['signature']), $ourPublic, OPENSSL_ALGO_SHA256));

            return json_decode($plain, true);
        };
        $status = 'Aborted';
        $signer = $nagadPrivate;
        Http::fake(function (Request $r) use ($open, $ourPublic, &$signer, &$status) {
            if (str_contains($r->url(), '/check-out/initialize/')) {
                $said = $open($r);
                $plain = json_encode(['paymentReferenceId' => 'REF9', 'challenge' => $said['challenge'].'X', 'acceptDateTime' => '20261222120000']);
                openssl_public_encrypt($plain, $sealed, $ourPublic, OPENSSL_PKCS1_PADDING);
                openssl_sign($plain, $signature, $signer, OPENSSL_ALGO_SHA256);

                return Http::response(['sensitiveData' => base64_encode($sealed), 'signature' => base64_encode($signature)]);
            }

            if (str_contains($r->url(), '/check-out/complete/REF9')) {
                $this->assertSame('160.00', $open($r)['amount']);

                return Http::response(['status' => 'Success', 'callBackUrl' => 'https://sandbox.mynagad.com/pay/REF9']);
            }

            return Http::response(['status' => $status, 'orderId' => str_replace('-', '', OnlinePayment::query()->orderByDesc('number')->value('number')), 'amount' => '160.00', 'issuerPaymentRefNo' => $status === 'Success' ? 'NGD5' : null]);
        });
        $this->visitor();
        $payment = $this->waiting(1, [], 'nagad');
        $this->assertSame(['REF9', 'https://sandbox.mynagad.com/pay/REF9'], [$payment->gateway_ref, $payment->pay_url]);
        $status = 'Success';
        $this->get(route('shop.pay.back', $payment->id).'?payment_ref_id=REF9&status=Success');
        $this->assertSame([OnlinePayment::PAID, 'NGD5'], [$payment->refresh()->state, $payment->txn_id]);

        // An answer not signed by Nagad is not believed.
        $signer = $ourPrivate;
        $this->add('1');
        $this->post(route('shop.checkout.store'), $this->form(160, ['payment' => 'nagad']))->assertSessionHasErrors('order');
        $this->assertSame(OnlinePayment::FAILED, $this->last()->state);
    }
}
