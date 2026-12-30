<?php

namespace App\Modules\SafeDeals\Tests;

use App\Models\AuditLog;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealOpinion;
use App\Modules\SafeDeals\Support\SafeDealGate;
use App\Modules\SafeDeals\Support\SafeDeals;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M80.18 Shut for everybody at the start; what opens it, what never does, and what happens to deals when it is shut again. Added by hand (batch 48). */
class SafeDealGateTest extends TestCase
{
    use SafeDealSetup;

    private const OPINION = ['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2026-12-20', 'words' => 'নমুনা মত, পরীক্ষার জন্য লেখা।', 'answer_from' => 'bank', 'answer_ref' => 'নমুনা চিঠি ১'];

    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function settings(array $over = []): array
    {
        return $over + ['on' => '1', 'min_taka' => '৫০০', 'max_taka' => '৫০,০০০', 'verified' => '1', 'out' => ['property', 'services', 'vehicles', 'animals'], 'answer_hours' => '24', 'pay_hours' => '24', 'hand_days' => '3', 'arrive_days' => '7',
            'look_hours' => '48', 'remind_hours' => '12', 'appeal_hours' => '48', 'return_days' => '7', 'change_reason' => 'পরীক্ষার জন্য'];
    }

    private function nothingAnywhere(Ad $ad): void
    {
        $words = ['নিরাপদ লেনদেন', 'safe_deals', 'id="safe_deal"'];
        $this->as($this->asker);

        foreach ([route('ads.show', $ad->slug), route('ads.category', ['category' => 'fridges', 'district' => 'all']), route('account.ad_chats.index'), route('account.home'), route('account.saved_ads')] as $url) {
            $page = $this->get($url)->assertOk();

            foreach ($words as $word) {
                $page->assertDontSee($word, false);
            }
        }

        foreach ([route('account.safe_deals.index'), route('account.safe_deals.account'), route('account.safe_deals.create', $ad->getKey()), route('account.safe_deals.show', 'SD-26-000001')] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->post(route('account.safe_deals.store', $ad->getKey()), ['form_key' => (string) Str::uuid7(), 'read' => '1'])->assertNotFound();
        $this->post(route('account.safe_deals.account.save'), ['kind' => 'bkash', 'holder_name' => 'করিম শেখ', 'number' => '01755667788', 'password' => 'password'])->assertNotFound();
        $this->as($this->person);
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertDontSee('নিরাপদ লেনদেন');
        $this->get(route('account.ads'))->assertOk()->assertDontSee('নিরাপদ লেনদেন');
        $this->assertSame(0, SafeDeal::query()->count());
    }

    public function test_shut_there_is_nothing_anywhere_and_no_half_step_opens_it(): void
    {
        $ad = $this->liveAd();
        $this->talk($ad);
        $this->nothingAnywhere($ad);
        SafeDealSettings::fake(['on' => true, 'min_taka' => 500, 'max_taka' => 50000]);
        $this->nothingAnywhere($ad);

        // The opinion alone does not open it either, nor a company whose money HisabDali would pass on.
        $gate = $this->openDeals(['on' => false]);
        $this->nothingAnywhere($ad);
        SafeDealSettings::fake(['on' => true, 'min_taka' => 500]);
        $this->nothingAnywhere($ad);
        SafeDealSettings::fake(['on' => true, 'min_taka' => 500, 'max_taka' => 50000]);
        $this->gateway(['settle_mode' => 'platform', 'legal_no' => 'L-1', 'legal_on' => '2026-12-01']);
        $this->assertContains('company', SafeDealGate::missing());
        $this->nothingAnywhere($ad);
        $this->gateway(['holds_money' => false]);
        $this->nothingAnywhere($ad);
        $this->gateway(['enabled' => false]);
        $this->nothingAnywhere($ad);
        $this->gateway();
        $this->assertTrue(SafeDealGate::open());
        $gate->forceFill(['shut_at' => now(), 'shut_reason' => 'পরীক্ষা'])->save();
        $this->nothingAnywhere($ad);
    }

    public function test_a_super_admin_opens_it_with_opinion_answer_and_sums(): void
    {
        SafeDealSettings::fake(null);
        $this->admin();
        $this->whole($this->get(route('admin.safe_deals.index')))->assertSee('আইনজীবীর মত লেখা নেই');
        $this->whole($this->get(route('admin.safe_deals.gate')))->assertSee('ধারা ৪(২)')->assertSee('আইনজীবী যাচাই করবেন')->assertSee(SafeDealGate::ACT)->assertSee(SafeDealGate::CIRCULAR)->assertSee('কোনো মত লেখা নেই');
        $this->whole($this->get(route('admin.safe_deals.settings')))->assertSee('সবচেয়ে কম আর সবচেয়ে বেশি');
        $this->whole($this->get(route('admin.ads.settings')))->assertSee('নিরাপদ লেনদেনের সেটিংস');

        foreach (array_keys(self::OPINION) as $box) {
            $this->post(route('admin.safe_deals.open'), [$box => ''] + self::OPINION)->assertSessionHasErrors($box);
        }

        $this->post(route('admin.safe_deals.open'), ['opinion_on' => now()->addDays(2)->toDateString()] + self::OPINION)->assertSessionHasErrors('opinion_on');
        $this->put(route('admin.safe_deals.settings.save'), $this->settings())->assertSessionHasErrors('on');
        $this->assertSame(0, SafeDealOpinion::query()->count());
        $this->post(route('admin.safe_deals.open'), self::OPINION)->assertSessionHasNoErrors()->assertRedirect(route('admin.safe_deals.gate'));
        $this->assertFalse(SafeDealGate::open());

        // No sum, no figure for a fee that is on, a wrong company: not on.
        $this->put(route('admin.safe_deals.settings.save'), $this->settings(['min_taka' => '']))->assertSessionHasErrors('on');
        $this->put(route('admin.safe_deals.settings.save'), $this->settings(['max_taka' => '১০০']))->assertSessionHasErrors('max_taka');
        $this->put(route('admin.safe_deals.settings.save'), $this->settings(['fee_on' => '1']))->assertSessionHasErrors(['fee_percent', 'fee_by']);
        $this->gateway(['settle_mode' => 'platform', 'legal_no' => 'L-1', 'legal_on' => '2026-12-01']);
        $this->put(route('admin.safe_deals.settings.save'), $this->settings())->assertSessionHasErrors('on');
        $this->gateway();
        $this->put(route('admin.safe_deals.settings.save'), $this->settings())->assertSessionHasNoErrors();
        $this->assertTrue(SafeDealGate::open());
        $this->assertSame([500, 50000, null, true], [SafeDealSettings::get('min_taka'), SafeDealSettings::get('max_taka'), SafeDealSettings::get('fee_bp'), SafeDealSettings::get('verified')]);
        $this->put(route('admin.safe_deals.settings.save'), $this->settings(['fee_on' => '1', 'fee_percent' => '১.২৫', 'fee_by' => 'seller']))->assertSessionHasNoErrors();
        $this->assertSame([125, 'seller', 22500], [SafeDealSettings::get('fee_bp'), SafeDealSettings::get('fee_by'), SafeDealSettings::fee(1800000)]);

        foreach (['index', 'gate', 'settings'] as $page) {
            $this->whole($this->withSession(['locale' => 'en'])->get(route('admin.safe_deals.'.$page)));
        }

        $this->withSession(['locale' => 'bn']);
        $this->get(route('admin.safe_deals.file'))->assertOk();
        $gate = SafeDealOpinion::query()->sole();
        $this->post(route('admin.safe_deals.shut', $gate), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.safe_deals.shut', $gate), ['reason' => 'নতুন আইন এসেছে'])->assertSessionHasNoErrors();
        $this->assertFalse((bool) SafeDealSettings::get('on'));

        // A new opinion does not switch it on by itself.
        $this->post(route('admin.safe_deals.open'), self::OPINION)->assertSessionHasNoErrors();
        $this->assertFalse(SafeDealGate::open());
        $this->whole($this->get(route('admin.safe_deals.gate')))->assertSee('নতুন আইন এসেছে');
        $this->assertSame(3, AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'admin.safe_deal.gate_%')->count());
        SafeDealSettings::save(['on' => false], 'পরীক্ষা শেষ');
    }

    public function test_others_look_or_stay_out(): void
    {
        foreach (['operations', 'finance', 'support'] as $role) {
            $this->admin($role);
            $this->get(route('admin.safe_deals.gate'))->assertOk()->assertDontSee('name="lawyer"', false);
            $this->get(route('admin.safe_deals.settings'))->assertOk()->assertDontSee('name="change_reason"', false);
            $this->post(route('admin.safe_deals.open'), self::OPINION)->assertForbidden();
            $this->put(route('admin.safe_deals.settings.save'), $this->settings())->assertForbidden();
        }

        $this->admin('content');
        $this->get(route('admin.safe_deals.index'))->assertForbidden();
        $this->assertSame(0, SafeDealOpinion::query()->count());
    }

    public function test_shut_while_deals_run_those_without_money_end_and_those_with_money_are_finished(): void
    {
        $gate = $this->openDeals();
        $paid = $this->paid();
        $asked = $this->asked($this->liveAd(['title' => 'টেবিল', 'slug' => 'table-1'], 2));
        $agreed = $this->agreed(deal: $this->asked($this->liveAd(['title' => 'চেয়ার', 'slug' => 'chair-1'], 3)));
        $payment = $this->begun($agreed);
        SafeDealSettings::fake(null);
        SafeDealSettings::save(['on' => true, 'min_taka' => 500, 'max_taka' => 50000], 'পরীক্ষা');
        $this->admin();
        $this->post(route('admin.safe_deals.shut', $gate), ['reason' => 'আইনজীবী মত বদলেছেন'])->assertSessionHasNoErrors();
        $this->assertSame([[SafeDeal::OFF, 'shut'], [SafeDeal::OFF, 'shut'], [SafeDeal::PAID, null]], [[$asked->refresh()->state, $asked->end_reason], [$agreed->refresh()->state, $agreed->end_reason], [$paid->refresh()->state, $paid->end_reason]]);
        $this->assertNull($agreed->ad->refresh()->reserved_at);

        // Money that was on its way for the one that ended goes back.
        TestGateway::say($payment, 'paid', txn: 'TSHUT1');
        $this->get(route('shop.pay.back', $payment->getKey()));
        $this->assertSame($agreed->pay_paisa, $this->backs($agreed));

        // The one with money goes on to its end; nothing new begins.
        $this->as($this->asker);
        $this->whole($this->get(route('account.safe_deals.index')))->assertSee('নতুন নিরাপদ লেনদেন এখন বন্ধ');
        $this->post(route('account.safe_deals.store', $asked->ad_id), ['form_key' => (string) Str::uuid7(), 'read' => '1'])->assertNotFound();
        $done = $this->good($this->person, $paid, 'hand', ['code' => $paid->code]);
        $this->assertSame(SafeDeal::DONE, $this->good($this->asker, $done, 'good')->state);
        $this->assertSame(0, SafeDeals::run()['shut']);
        $this->assertMoneyFits();
        $this->as($this->newPerson());
        $this->get(route('account.safe_deals.index'))->assertNotFound();
    }
}
