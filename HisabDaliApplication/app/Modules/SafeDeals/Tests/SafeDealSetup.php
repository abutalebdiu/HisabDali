<?php

namespace App\Modules\SafeDeals\Tests;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Tests\AdChatTestSetup;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\PaymentSecurity\Support\Checks;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealOpinion;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use App\Modules\SellerPayouts\Support\PayoutSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** A verified seller (রহিম) with a fridge for ৳18,000, a buyer (করিম), and safe deals that are shut until openDeals(). Only the pretend gateway. Added by hand (batch 48). */
trait SafeDealSetup
{
    use AdChatTestSetup {
        setUp as setUpChats;
        tearDown as tearDownChats;
    }

    private const WORDS = 'সন্ধ্যায় বাজারের মোড়ে দেখা করব।';

    protected function setUp(): void
    {
        $this->setUpChats();
        config(['hisabdali.online_payments.test_gateway' => true, 'hisabdali.storefront.sample_products' => false]);
        $this->gateway();
        PayoutSettings::fake(['two_people' => true]);
        SafeDealSettings::fake();
        $this->verify($this->person);
    }

    protected function tearDown(): void
    {
        SafeDealSettings::fake(null);
        PayoutSettings::fake(null);
        $this->tearDownChats();
    }

    /** @param array<string, mixed> $over */
    private function gateway(array $over = []): PaymentGateway
    {
        $row = PaymentGateway::query()->where('key', 'test')->first() ?? new PaymentGateway;
        $row->forceFill($over + ['key' => 'test', 'enabled' => true, 'sandbox' => true, 'agreement_no' => 'HD-2026/7', 'agreement_on' => '2026-12-01', 'holds_money' => true, 'settle_mode' => 'provider'])->save();

        return $row;
    }

    /** @param array<string, mixed> $over settings */
    private function openDeals(array $over = []): SafeDealOpinion
    {
        $row = (new SafeDealOpinion)->forceFill(['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2026-12-20', 'words' => 'নমুনা মত, পরীক্ষার জন্য লেখা।', 'answer_from' => 'bank', 'answer_ref' => 'নমুনা চিঠি ১']);
        $row->save();
        SafeDealSettings::fake($over + ['on' => true, 'min_taka' => 500, 'max_taka' => 50000]);

        return $row;
    }

    private function verify(User $user): void
    {
        (new IdentityCheck)->forceFill(['number' => 'NID-'.Str::random(8), 'user_id' => $user->getKey(), 'state' => IdentityCheck::VERIFIED, 'agreed_at' => now(), 'sent_at' => now(), 'decided_at' => now()])->save();
    }

    /** The buyer asks on the page of the ad. */
    private function asks(Ad $ad, ?User $who = null, array $over = []): TestResponse
    {
        $this->as($who ?? $this->asker);

        return $this->post(route('account.safe_deals.store', $ad->getKey()), $over + ['form_key' => (string) Str::uuid7(), 'words' => 'আজকেই নিতে চাই।', 'read' => '1']);
    }

    private function asked(?Ad $ad = null, ?User $who = null): SafeDeal
    {
        $ad ??= $this->liveAd();
        $this->asks($ad, $who)->assertSessionHasNoErrors()->assertRedirect();

        return SafeDeal::query()->where('ad_id', $ad->getKey())->where('buyer_id', ($who ?? $this->asker)->getKey())->latest('id')->firstOrFail();
    }

    /** @param array<string, mixed> $data */
    private function press(User $who, SafeDeal $deal, string $what, array $data = []): TestResponse
    {
        $this->as($who);

        return $this->post(route('account.safe_deals.'.$what, $deal->number), $data);
    }

    /** @param array<string, mixed> $data */
    private function good(User $who, SafeDeal $deal, string $what, array $data = []): SafeDeal
    {
        $this->press($who, $deal, $what, $data)->assertSessionHasNoErrors()->assertRedirect();

        return $deal->refresh();
    }

    private function agreed(string $way = 'person', ?SafeDeal $deal = null): SafeDeal
    {
        return $this->good($this->person, $deal ?? $this->asked(), 'agree', ['way' => $way, 'way_words' => self::WORDS, 'read' => '1']);
    }

    private function begun(SafeDeal $deal): OnlinePayment
    {
        $this->good($this->asker, $deal, 'pay', ['gateway' => 'test']);

        return OnlinePayment::query()->where('about_id', $deal->getKey())->latest('id')->firstOrFail();
    }

    private function paid(string $way = 'person', ?SafeDeal $deal = null): SafeDeal
    {
        $deal = $deal ?? $this->agreed($way);
        $payment = $this->begun($deal);
        TestGateway::say($payment, Outcome::PAID);
        $this->get(route('shop.pay.back', $payment->getKey()))->assertRedirect(route('account.safe_deals.show', $deal->number));

        return $deal->refresh();
    }

    /** With the buyer, the hours to look have begun. */
    private function looking(string $way = 'person', ?SafeDeal $deal = null): SafeDeal
    {
        $deal = $this->paid($way, $deal);

        if ($way === 'person') {
            return $this->good($this->person, $deal, 'hand', ['code' => $deal->code]);
        }

        $this->good($this->person, $deal, 'send', ['courier_name' => 'সুন্দরবন', 'courier_no' => 'SB-১২৩৪']);

        return $this->good($this->asker, $deal, 'got');
    }

    private function troubled(): SafeDeal
    {
        return $this->good($this->asker, $this->looking(), 'trouble', ['reason' => 'broken', 'words' => 'দরজা বন্ধ হয় না।']);
    }

    private function admin(string $role = 'super'): User
    {
        auth('web')->logout();

        return $this->signInAdmin([$role]);
    }

    /** Back, due or sent, in paisa. */
    private function backs(SafeDeal $deal): int
    {
        return (int) DB::table('payment_refunds as r')->join('online_payments as p', 'p.id', '=', 'r.online_payment_id')->where('p.about_id', $deal->getKey())->sum('r.amount_paisa');
    }

    /** Every paisa that came has one place, asked in this test and by the check of the admin. */
    private function assertMoneyFits(): void
    {
        $in = (int) OnlinePayment::query()->where('purpose', 'safe_deal')->where('state', 'paid')->sum('received_paisa');
        $h = DB::table('safe_deal_holds')->selectRaw("coalesce(sum(amount_paisa - refund_paisa - fee_paisa - released_paisa) filter (where state = 'held'), 0) as kept, coalesce(sum(released_paisa), 0) as sent, coalesce(sum(fee_paisa), 0) as fee")->first();
        $back = (int) DB::table('payment_refunds as r')->join('online_payments as p', 'p.id', '=', 'r.online_payment_id')->where('p.purpose', 'safe_deal')->sum('r.amount_paisa');
        $this->assertSame($in, (int) $h->kept + $back + (int) $h->sent + (int) $h->fee);
        $sums = collect(Checks::all(collect()))->firstWhere('key', 'sums');
        $this->assertTrue($sums['ok'], json_encode($sums));
        $this->assertTrue(collect(Checks::all(collect()))->firstWhere('key', 'constraints')['ok'], json_encode(collect(Checks::all(collect()))->firstWhere('key', 'constraints')));
    }

    private function whole(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/@-])(safe_deals(?:_admin)?|ui|ad_chat|seller_payout|online_payment|site)\.[a-z_]+/', strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $page->getContent())));

        return $page;
    }

    private function chatOf(SafeDeal $deal): AdChat
    {
        return AdChat::query()->findOrFail($deal->ad_chat_id);
    }
}
