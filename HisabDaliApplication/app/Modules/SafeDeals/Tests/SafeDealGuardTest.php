<?php

namespace App\Modules\SafeDeals\Tests;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Support\SafeDealCodes;
use App\Modules\SafeDeals\Support\SafeDealException;
use App\Modules\SafeDeals\Support\SafeDealGate;
use App\Modules\SafeDeals\Support\SafeDeals;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use App\Modules\SafeDeals\Support\SafeDealTroubles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** M80.18 Side doors of a safe deal: half a form while it is shut, money that comes after it was shut, people shut out before the money came, guessing the code, an ad whose days are over, and an account changed when the money has gone. Added by hand (batch 48). */
class SafeDealGuardTest extends TestCase
{
    use SafeDealSetup;

    public function test_shut_also_a_half_filled_form_and_a_guest_find_nothing(): void
    {
        $ad = $this->liveAd();
        $this->as($this->asker);

        foreach ([route('account.safe_deals.store', $ad->getKey()), route('account.safe_deals.account.save'), route('account.safe_deals.agree', 'SD-26-000001')] as $url) {
            $this->post($url)->assertNotFound();
        }

        auth('web')->logout();
        $this->get(route('account.safe_deals.index'))->assertNotFound();
        $this->openDeals();
        $this->get(route('account.safe_deals.index'))->assertRedirect();
    }

    public function test_an_old_switch_does_not_open_it_with_a_new_opinion(): void
    {
        SafeDealSettings::fake(null);
        SafeDealSettings::save(['on' => true, 'min_taka' => 500, 'max_taka' => 50000], 'পরীক্ষা');
        $this->admin();
        $this->post(route('admin.safe_deals.open'), ['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2026-12-20', 'words' => 'নমুনা মত, পরীক্ষার জন্য লেখা।', 'answer_from' => 'bank', 'answer_ref' => 'নমুনা চিঠি ১'])->assertSessionHasNoErrors();
        $this->assertFalse(SafeDealGate::open());
    }

    public function test_money_that_comes_after_it_was_shut_or_to_a_company_that_does_not_keep_it_goes_back(): void
    {
        $gate = $this->openDeals();
        $deal = $this->agreed();
        $payment = $this->begun($deal);
        // The job has not come by yet: the deal still waits for the money.
        $gate->forceFill(['shut_at' => now(), 'shut_reason' => 'পরীক্ষা'])->save();
        TestGateway::say($payment, Outcome::PAID, txn: 'TG1');
        $this->get(route('shop.pay.back', $payment->getKey()));
        $this->assertSame([SafeDeal::AGREED, 1800000, 0], [$deal->refresh()->state, $this->backs($deal), DB::table('safe_deal_holds')->count()]);
        SafeDeals::run();
        $this->assertSame([SafeDeal::OFF, 'shut'], [$deal->refresh()->state, $deal->end_reason]);
        $this->assertMoneyFits();

        $gate->forceFill(['shut_at' => null, 'shut_reason' => null])->save();
        $next = $this->agreed(deal: $this->asked($deal->ad));
        $payment = $this->begun($next);
        $this->gateway(['settle_mode' => 'platform', 'legal_no' => 'L-1', 'legal_on' => '2026-12-01']);
        TestGateway::say($payment, Outcome::PAID, txn: 'TG2');
        $this->get(route('shop.pay.back', $payment->getKey()));
        $this->assertSame([SafeDeal::AGREED, 1800000], [$next->refresh()->state, $this->backs($next)]);
        $this->assertMoneyFits();
    }

    public function test_no_money_for_people_who_were_shut_out_after_the_yes(): void
    {
        $this->openDeals();
        $deal = $this->agreed();
        $no = function (string $what) use ($deal) {
            $this->press($this->asker, $deal, 'pay', ['gateway' => 'test'])->assertSessionHasErrors('deal');
            $this->assertSame(0, OnlinePayment::query()->count(), $what);
        };

        $marks = DB::table('identity_checks')->get()->map(fn ($r) => (array) $r)->all();
        DB::table('identity_checks')->delete();
        $no('the mark of the seller is gone');
        DB::table('identity_checks')->insert($marks);
        $this->person->forceFill(['status' => 'blocked'])->save();
        $no('the account of the seller is stopped');
        $this->person->forceFill(['status' => 'active', 'is_minor' => true])->save();
        $no('the seller is a child');
        $this->person->forceFill(['is_minor' => false])->save();
        $this->asker->forceFill(['is_minor' => true])->save();
        $no('the buyer is a child');
        $this->asker->forceFill(['is_minor' => false])->save();
        $this->ban($this->asker);
        $no('the buyer is shut out');
        DB::table('ad_sanctions')->delete();
        $this->begun($deal);
        $this->assertSame(1, OnlinePayment::query()->count());
    }

    public function test_guesses_that_come_at_the_same_moment_are_all_counted(): void
    {
        $this->openDeals();
        $deal = $this->paid();
        // This request read the deal before the others had guessed.
        $old = SafeDeal::query()->findOrFail($deal->getKey());
        $max = (int) SafeDealSettings::get('code_tries');
        SafeDeal::query()->whereKey($deal->getKey())->update(['code_tries' => $max]);

        try {
            SafeDealCodes::check($old, $this->person, (string) $deal->code);
            $this->fail('one guess too many');
        } catch (SafeDealException $e) {
            $this->assertSame('code_locked', $e->reason);
        }

        $this->assertSame($max, $deal->refresh()->code_tries);
    }

    public function test_an_ad_whose_days_are_over_is_not_rewritten_beside_the_deal(): void
    {
        $this->openDeals();
        $deal = $this->paid();
        $ad = $deal->ad;
        $ad->forceFill(['state' => Ad::EXPIRED, 'expires_at' => now()->subMinute()])->save();
        $this->as($this->person);

        foreach (['again', 'change', 'close'] as $what) {
            $this->post(route('account.ads.'.$what, $ad))->assertSessionHasErrors();
            $this->assertSame(Ad::EXPIRED, $ad->refresh()->state, $what);
        }

        $deal = $this->good($this->person, $deal, 'hand', ['code' => $deal->code]);
        $this->assertSame([SafeDeal::DONE, Ad::SOLD], [$this->good($this->asker, $deal, 'good')->state, $ad->refresh()->state]);
    }

    public function test_an_account_changed_after_the_money_went_never_makes_it_go_twice(): void
    {
        $this->openDeals();
        $deal = $this->good($this->asker, $this->looking(), 'good');
        $this->person->forceFill(['password' => Hash::make('gopon-kotha')])->save();
        $save = function (string $number) {
            $this->as($this->person);
            $this->post(route('account.safe_deals.account.save'), ['kind' => 'bkash', 'holder_name' => 'রহিম মিয়া', 'number' => $number, 'password' => 'gopon-kotha'])->assertSessionHasNoErrors();
        };
        $save('01899123456');
        $this->travel(49)->hours();
        $this->admin('finance');
        $this->post(route('admin.safe_deals.approve', $deal->number))->assertSessionHas('success');

        // The company has sent it; before that is written down the seller types another account.
        $save('01899123457');
        $this->admin('finance');
        $page = (string) $this->whole($this->get(route('admin.safe_deals.show', $deal->number)))->assertSee('আগের অ্যাকাউন্টে')->getContent();
        $this->assertStringNotContainsString('01899123456', $page);
        $this->assertStringNotContainsString('01899123457', $page);
        $this->whole($this->withSession(['locale' => 'en'])->get(route('admin.safe_deals.show', $deal->number)))->assertSee('Approve again for the new account')->assertSee('before it was changed');
        $this->withSession(['locale' => 'bn']);
        $form = ['reference' => 'BKPAY-91', 'sent_on' => now('Asia/Dhaka')->toDateString()];
        $this->post(route('admin.safe_deals.sent', $deal->number), $form)->assertSessionHas('error', __('safe_deals_admin.errors.account_changed'));
        $this->assertSame('approved', $deal->payout()->value('state'));
        $this->post(route('admin.safe_deals.sent', $deal->number), $form + ['went' => '1'])->assertSessionHas('success');
        $deal->refresh();
        $this->assertSame(['sent', 'BKPAY-91', '3456', 1800000], [$deal->payout->state, $deal->payout->reference, $deal->payout->account->last4, $deal->hold->released_paisa]);
        $this->travel(49)->hours();
        $this->admin('finance');
        $this->post(route('admin.safe_deals.approve', $deal->number))->assertSessionHas('error');
        $this->assertSame(1, DB::table('safe_deal_payouts')->count());
        $this->assertMoneyFits();
    }

    public function test_the_words_of_somebody_who_goes_also_leave_a_problem_an_admin_opened(): void
    {
        $this->openDeals();
        $deal = $this->looking();
        SafeDealTroubles::openByAdmin($deal, 'দেখছি কী হয়েছে।', $this->admin());
        $this->good($this->asker, $deal, 'answer', ['words' => 'আমার বাসা ১২ নম্বর গলি।']);
        DB::transaction(fn () => SafeDeals::forget((string) $this->asker->getKey()));
        $this->assertNull($deal->troubles()->value('other_words'));
    }
}
