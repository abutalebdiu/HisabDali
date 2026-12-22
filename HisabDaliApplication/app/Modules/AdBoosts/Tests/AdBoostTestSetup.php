<?php

namespace App\Modules\AdBoosts\Tests;

use App\Models\User;
use App\Modules\AdBoosts\Models\AdOrder;
use App\Modules\AdBoosts\Models\AdPrice;
use App\Modules\AdReview\Database\Seeders\AdRejectReasonSeeder;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Tests\AdTestSetup;
use App\Modules\Classifieds\Tests\LiveAds;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** Everything is sold at a general price, one live ad of the person, and short ways to buy, to pay and to approve. No real company is ever called. Added by hand (batch 20). */
trait AdBoostTestSetup
{
    use AdTestSetup {
        AdTestSetup::setUp as setUpAds;
    }
    use LiveAds;

    private const ON = ['extra_on' => 1, 'bump_on' => 1, 'top_on' => 1, 'urgent_on' => 1, 'highlight_on' => 1, 'spotlight_on' => 1];

    protected function setUp(): void
    {
        $this->setUpAds();
        Carbon::setTestNow(Carbon::parse('2027-01-10 09:00', 'Asia/Dhaka'));
        $this->seed(AdRejectReasonSeeder::class);
        AdSettings::fake(self::ON);

        foreach (['extra' => [null, 5000], 'bump' => [null, 2000], 'top' => [7, 14000], 'urgent' => [7, 7000], 'highlight' => [7, 3500], 'spotlight' => [7, 70000]] as $feature => [$days, $paisa]) {
            $this->price($feature, $days, $paisa);
        }

        config(['hisabdali.online_payments.test_gateway' => true]);
    }

    /** @param array<string, mixed> $over */
    private function price(string $feature, ?int $days, int $paisa, array $over = []): AdPrice
    {
        return AdPrice::create($over + ['feature' => $feature, 'days' => $days, 'price_paisa' => $paisa, 'is_active' => true]);
    }

    /** @param array<string, mixed> $over */
    private function myAd(array $over = [], string $title = 'Walton ফ্রিজ ২৫২ লিটার'): Ad
    {
        return $this->liveAd($title, 'fridges', $over, $this->person);
    }

    private function asPerson(?User $user = null): static
    {
        $this->actingAs($user ?? $this->person, 'web');
        $this->freshAccess();

        return $this;
    }

    private function pick(Ad $ad, string $pick): TestResponse
    {
        return $this->asPerson()->post(route('account.ads.boost.store', $ad), ['pick' => $pick]);
    }

    /** An order that waits for its money. */
    private function buy(Ad $ad, string $pick): AdOrder
    {
        $this->pick($ad, $pick)->assertSessionHasNoErrors()->assertRedirect();

        return AdOrder::query()->where('ad_id', $ad->getKey())->where('feature', explode(':', $pick)[0])->orderByDesc('number')->firstOrFail();
    }

    /** @param array<string, mixed> $over */
    private function hand(string $txn, array $over = []): array
    {
        return $over + ['method' => 'bkash', 'sender_account' => '০১৭১১০০০০০১', 'txn_id' => $txn, 'paid_on' => now('Asia/Dhaka')->toDateString()];
    }

    private function send(AdOrder $order, string $txn): TestResponse
    {
        return $this->asPerson()->post(route('account.ad_orders.pay', $order), $this->hand($txn));
    }

    private function approve(AdOrder $order, array $over = []): TestResponse
    {
        $this->signInAdmin(['finance']);

        return $this->patch(route('admin.ad_orders.approve', $order), $over + ['amount_received' => (string) ($order->total_paisa / 100)]);
    }

    /** Bought, paid by hand and approved. */
    private function paid(Ad $ad, string $pick): AdOrder
    {
        static $n = 0;
        $order = $this->buy($ad, $pick);
        $this->send($order, 'BKTXN'.str_pad((string) ++$n, 5, '0', STR_PAD_LEFT))->assertSessionHasNoErrors();
        $this->approve($order)->assertSessionHasNoErrors()->assertRedirect();
        $this->asPerson();

        return $order->refresh();
    }

    private function gateway(): void
    {
        (new PaymentGateway)->forceFill(['key' => 'test', 'enabled' => false, 'fees_enabled' => true, 'sandbox' => true, 'agreement_no' => 'HD-2026/7', 'agreement_on' => '2026-12-01'])->save();
    }

    private function press(AdOrder $order): OnlinePayment
    {
        $this->asPerson()->post(route('account.ad_orders.online', $order), ['gateway' => 'test'])->assertSessionHasNoErrors()->assertRedirect();

        return OnlinePayment::query()->orderByDesc('created_at')->orderByDesc('number')->firstOrFail();
    }

    private function comesBack(OnlinePayment $payment, string $state = Outcome::PAID): OnlinePayment
    {
        TestGateway::say($payment, $state);
        $this->get(route('shop.pay.back', $payment->id))->assertStatus(303);

        return $payment->refresh();
    }

    /** All notices in the app of this person, newest first, as one text. */
    private function told(?User $user = null): string
    {
        return (string) json_encode(DB::table('notifications')->where('user_id', ($user ?? $this->person)->getKey())->where('channel', 'in_app')->orderByDesc('created_at')->orderByDesc('id')->get(), JSON_UNESCAPED_UNICODE);
    }

    /** Words of the language files that are missing show as their keys. */
    private function assertWordsThere(TestResponse $page, string $where): void
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/\b(ad_boosts|ad_prices|classifieds|platform_pay|sms_payments|invoice_payments|admin|ui|market|billing|home_content)\.[a-z_]+(\.[a-z0-9_]+)*\b/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', (string) $page->getContent())), $where);
    }
}
