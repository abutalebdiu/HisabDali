<?php

namespace App\Modules\PlatformPay\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\AiCredits\Models\AiCreditOrder;
use App\Modules\AiCredits\Support\AiCreditSettings;
use App\Modules\AiCredits\Tests\AiCreditTestSetup;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Models\PlatformInvoice;
use App\Modules\Billing\Support\BillingSettings;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\Plans;
use App\Modules\Billing\Support\PlatformInvoices;
use App\Modules\Billing\Support\Prices;
use App\Modules\Billing\Support\Subscriptions;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\SmsPacks\Models\SmsPack;
use App\Modules\SmsPurchases\Models\SmsOrder;
use App\Modules\SmsPurchases\Support\SmsOrders;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** One owner with a fee invoice, an SMS order and an AI credit order to pay, and the pretend gateway open for fees only. No real company is ever called. Added by hand (batch 16). */
trait PlatformPayTestSetup
{
    use AiCreditTestSetup;
    use AiTestSetup;

    private Business $business;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->aiSetUp();
        AiCreditSettings::fake([]);
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2027-01-10 09:00', 'Asia/Dhaka'));
        config(['hisabdali.online_payments.test_gateway' => true]);
        $this->gateway('test');
        FeeSettings::fake(['enabled' => true]);
        $this->forget();
        ['business' => $this->business, 'user' => $this->owner] = $this->aiOwner();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        FeeSettings::flush();
        AiCreditSettings::flush();
        $this->forget();
        $this->aiTearDown();
        parent::tearDown();
    }

    private function forget(): void
    {
        Plans::flush();
        Prices::flush();
        Subscriptions::flush();
    }

    /** @param array<string, mixed> $over */
    private function gateway(string $key, array $over = []): PaymentGateway
    {
        $row = PaymentGateway::query()->where('key', $key)->first() ?? new PaymentGateway;
        $row->forceFill($over + ['key' => $key, 'enabled' => false, 'fees_enabled' => true, 'sandbox' => true, 'agreement_no' => 'HD-2026/7', 'agreement_on' => '2026-12-01'])->save();

        return $row;
    }

    /** The business is limited, with an invoice from today. */
    private function invoice(): PlatformInvoice
    {
        $today = BillingSettings::today();
        $row = Subscriptions::for($this->business) ?? Subscriptions::createFor($this->business);
        $row->forceFill(['status' => BusinessSubscription::LIMITED, 'trial_used_at' => now(), 'trial_starts_on' => $today->subDays(50)->toDateString(), 'trial_ends_on' => $today->subDays(20)->toDateString(), 'grace_ends_on' => $today->subDays(13)->toDateString()])->save();
        $this->forget();

        return PlatformInvoices::forBusiness($this->business, 'owner', (string) $this->owner->getKey());
    }

    private function smsOrder(): SmsOrder
    {
        $pack = SmsPack::query()->first();

        if ($pack === null) {
            $pack = new SmsPack(['name_bn' => '১০০০ SMS', 'name_en' => '1000 SMS', 'sms_count' => 1000, 'valid_days' => 0, 'sort' => 0]);
            $pack->forceFill(['price_paisa' => 38000, 'status' => SmsPack::ACTIVE])->save();
        }

        return SmsOrders::place($this->business, $pack, 1, (string) $this->owner->getKey());
    }

    private function creditOrder(): AiCreditOrder
    {
        return $this->order($this->business, $this->owner);
    }

    private function asOwner(): void
    {
        $this->actingAs($this->owner)->withSession([CurrentBusiness::SESSION_KEY => $this->business->getKey()]);
        $this->freshAccess();
    }

    private function last(): OnlinePayment
    {
        return OnlinePayment::query()->orderByDesc('created_at')->orderByDesc('number')->firstOrFail();
    }

    /** Presses "pay now"; the payment waits at the company. */
    private function press(string $route, string $id, string $way = 'test'): OnlinePayment
    {
        $before = OnlinePayment::query()->count();
        $this->post(route($route, $id), ['gateway' => $way])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($before + 1, OnlinePayment::query()->count());

        return $this->last();
    }

    /** The company has the money; the browser comes back without a session. */
    private function comesBack(OnlinePayment $payment, string $state = Outcome::PAID, ?int $paisa = null, ?string $txn = null): OnlinePayment
    {
        TestGateway::say($payment, $state, $paisa, $txn);
        $this->get(route('shop.pay.back', $payment->id))->assertStatus(303);

        return $payment->refresh();
    }

    /** @param array<string, mixed> $over */
    private function hand(string $txn, int $paisa, array $over = []): array
    {
        return $over + ['method' => 'bkash', 'sender_account' => '+8801711000001', 'txn_id' => $txn, 'amount_paid_paisa' => $paisa, 'paid_on' => now('Asia/Dhaka')->toDateString()];
    }
}
