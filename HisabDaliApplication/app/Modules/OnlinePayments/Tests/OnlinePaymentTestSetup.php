<?php

namespace App\Modules\OnlinePayments\Tests;

use App\Modules\Commission\Tests\CommissionTestSetup;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Models\PaymentHold;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\SellerPayouts\Support\PayoutSettings;
use Illuminate\Support\Facades\Http;

/** The seller of CommissionTestSetup, the pretend gateway switched on, and short ways to an order paid online. No real company is ever called. Added by hand (batch 15). */
trait OnlinePaymentTestSetup
{
    use CommissionTestSetup {
        setUp as setUpCommission;
        tearDown as tearDownCommission;
    }

    protected function setUp(): void
    {
        $this->setUpCommission();
        Http::preventStrayRequests();
        config(['hisabdali.online_payments.test_gateway' => true]);
        $this->gateway('test');
        // One order alone can be written down as sent only while payouts do not need two people (M18.11); see SellerPayouts for those.
        PayoutSettings::fake(['two_people' => false]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        PayoutSettings::fake(null);
        $this->tearDownCommission();
    }

    /** @param array<string, mixed> $over */
    private function gateway(string $key, array $over = []): PaymentGateway
    {
        $row = PaymentGateway::query()->where('key', $key)->first() ?? new PaymentGateway;
        $row->forceFill($over + ['key' => $key, 'enabled' => true, 'sandbox' => true, 'agreement_no' => 'HD-2026/7', 'agreement_on' => '2026-12-01', 'holds_money' => true])->save();

        return $row;
    }

    /** So many kg (৳110 each, ৳50 delivery) ordered and waiting for the money at the pretend gateway. */
    private function waiting(int $kg = 5, array $over = [], string $way = 'test'): OnlinePayment
    {
        $this->add((string) $kg);
        $this->post(route('shop.checkout.store'), $this->form(110 * $kg + 50, $over + ['payment' => $way]))->assertSessionHasNoErrors()->assertRedirect();

        return $this->last();
    }

    private function last(): OnlinePayment
    {
        return OnlinePayment::query()->orderByDesc('created_at')->orderByDesc('number')->firstOrFail();
    }

    private function part(OnlinePayment $payment): SellerOrder
    {
        return $payment->shopOrder->parts()->withoutGlobalScope('business')->firstOrFail();
    }

    /** The company has the money; the buyer comes back. */
    private function pays(OnlinePayment $payment, string $state = Outcome::PAID, ?int $paisa = null, ?string $txn = null): OnlinePayment
    {
        TestGateway::say($payment, $state, $paisa, $txn);
        $this->get(route('shop.pay.back', $payment->id))->assertRedirect(route('shop.order', $payment->shopOrder->number));

        return $payment->refresh();
    }

    private function paidOrder(int $kg = 5, array $over = []): SellerOrder
    {
        $this->visitor();

        return $this->part($this->pays($this->waiting($kg, $over)));
    }

    /** With the buyer, the money at the company. */
    private function got(int $kg = 5): SellerOrder
    {
        $order = $this->paidOrder($kg);
        SellerOrders::accept($this->business, $order, $this->ownerId);
        SellerOrders::pack($this->business, $order, $this->ownerId);
        SellerOrders::handOver($this->business, $order, ['carrier_kind' => 'own'], $this->ownerId);
        $order = SellerOrders::delivered($this->business, $order->refresh(), null, $this->ownerId);
        $this->asSeller();

        return $order;
    }

    private function hold(SellerOrder $order): ?PaymentHold
    {
        return Holds::of($order);
    }

    /** What an account holds, paisa, debit less credit. */
    private function inBooks(?string $accountId): int
    {
        return $accountId === null ? 0 : (int) \Illuminate\Support\Facades\DB::table('ledger_lines')->where('account_id', $accountId)->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n');
    }
}
