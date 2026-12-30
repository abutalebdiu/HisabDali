<?php

namespace App\Modules\SafeDeals\Tests;

use App\Modules\AdChats\Models\AdChat;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\OnlinePayments\Gateways\Outcome;
use App\Modules\OnlinePayments\Gateways\TestGateway;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Modules\SafeDeals\Models\SafeDealPhoto;
use App\Modules\SafeDeals\Support\SafeDeals;
use App\Modules\SafeDeals\Support\SafeDealSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M80.18 The way of a deal from the page of the ad to "it is all right", and every way out before the thing was given. Added by hand (batch 48). */
class SafeDealFlowTest extends TestCase
{
    use SafeDealSetup;

    public function test_in_person_from_the_ad_to_the_end_with_the_code(): void
    {
        $this->openDeals();
        $ad = $this->liveAd();
        $this->as($this->asker);
        $this->whole($this->get(route('ads.show', $ad->slug)))->assertSee('নিরাপদ লেনদেন চান')->assertSee('পেমেন্ট কোম্পানির কাছে');
        $this->whole($this->get(route('account.safe_deals.create', $ad->getKey())))->assertSee('৳১৮,০০০')->assertSee('HisabDali-র কাছে নয়')->assertDontSee('ফি (');
        $this->asks($ad, over: ['read' => ''])->assertSessionHasErrors('read');
        $deal = $this->asked($ad);
        $this->assertSame([SafeDeal::ASKED, 1800000, 0, 1800000], [$deal->state, $deal->price_paisa, $deal->fee_paisa, $deal->pay_paisa]);
        $this->assertSame(1, $this->heard((string) $this->person->id, 'ad.for_poster'));
        $this->assertNull($ad->refresh()->reserved_at);

        // The seller sees it, on the page and in the talk; the buyer cannot say yes for him.
        $this->press($this->asker, $deal, 'agree', ['way' => 'person', 'way_words' => self::WORDS, 'read' => '1'])->assertSessionHasErrors('deal');
        $this->as($this->person);
        $this->assertNoNumber($this->whole($this->get(route('account.safe_deals.show', $deal->number)))->assertSee('আজকেই নিতে চাই'));
        $this->whole($this->get(route('account.ad_chats.show', $deal->ad_chat_id)))->assertSee('৳১৮,০০০ দামে নিরাপদ লেনদেন চেয়েছেন')->assertSee('নিরাপদ লেনদেন দেখুন');
        $deal = $this->agreed(deal: $deal);
        $this->assertSame(SafeDeal::AGREED, $deal->state);
        $this->assertNotNull($ad->refresh()->reserved_at);
        $this->signedOut();
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee('রিজার্ভ');

        $deal = $this->paid(deal: $deal);
        $this->assertSame([SafeDeal::PAID, 'held', 1800000], [$deal->state, $deal->hold->state, $deal->hold->amount_paisa]);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $deal->code);
        $this->assertStringNotContainsString($deal->code, (string) DB::table('safe_deals')->value('code'));
        $bangla = strtr($deal->code, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
        $this->as($this->asker);
        $this->whole($this->get(route('account.safe_deals.show', $deal->number)))->assertSee('data-code>'.$bangla, false);
        $this->as($this->person);
        $this->assertStringNotContainsString('data-code', (string) $this->whole($this->get(route('account.safe_deals.show', $deal->number)))->assertSee('ক্রেতার ৪ সংখ্যার কোড')->getContent());

        // Bangla digits; a wrong one first.
        $this->press($this->person, $deal, 'hand', ['code' => $deal->code === '0000' ? '1111' : '0000'])->assertSessionHasErrors('code');
        $this->assertSame(1, $deal->refresh()->code_tries);
        $this->press($this->asker, $deal, 'hand', ['code' => $bangla])->assertSessionHasErrors('deal');
        $deal = $this->good($this->person, $deal, 'hand', ['code' => $bangla]);
        $this->assertSame([SafeDeal::LOOKING, null], [$deal->state, $deal->code]);
        $this->assertEqualsWithDelta(48, now()->diffInHours($deal->look_until), 0.1);
        $this->press($this->person, $deal, 'good')->assertSessionHasErrors('deal');
        $this->press($this->asker, $deal, 'off')->assertSessionHasErrors('deal');
        $deal = $this->good($this->asker, $deal, 'good');
        $this->assertSame([SafeDeal::DONE, 'due', 1800000], [$deal->state, $deal->payout->state, $deal->payout->net_paisa]);
        $ad->refresh();
        $this->assertSame([Ad::SOLD, 1800000, null], [$ad->state, $ad->sold_paisa, $ad->reserved_at]);
        $this->assertSame(['asked', 'agreed', 'paid', 'handed', 'done_good'], $deal->steps()->pluck('what')->all());
        $this->assertMoneyFits();
        $this->assertStringNotContainsString($bangla, (string) DB::table('notifications')->get()->toJson(JSON_UNESCAPED_UNICODE));

        foreach ([$this->asker, $this->person] as $who) {
            $this->as($who);
            $this->whole($this->withSession(['locale' => 'en'])->get(route('account.safe_deals.show', $deal->number)))->assertSee('What happened');
            $this->whole($this->get(route('account.safe_deals.index')))->assertSee('Done');
            $this->withSession(['locale' => 'bn']);
        }
    }

    public function test_by_courier_and_silence_only_after_a_word(): void
    {
        $this->openDeals();
        $deal = $this->paid('courier');
        $this->assertNull($deal->code);
        $this->press($this->person, $deal, 'hand', ['code' => '1234'])->assertSessionHasErrors('deal');
        $this->press($this->person, $deal, 'send', ['courier_name' => 'সুন্দরবন', 'courier_no' => ''])->assertSessionHasErrors('courier_no');
        $deal = $this->good($this->person, $deal, 'send', ['courier_name' => 'সুন্দরবন', 'courier_no' => 'SB-1234', 'photos' => [$this->picture(7)]]);
        $this->assertSame(SafeDeal::SENT, $deal->state);
        $photo = SafeDealPhoto::query()->sole();
        $this->as($this->asker);
        $this->whole($this->get(route('account.safe_deals.show', $deal->number)))->assertSee('SB-1234')->assertSee(route('account.safe_deals.photo', [$deal->number, $photo]));
        $this->get(route('account.safe_deals.photo', [$deal->number, $photo]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->as($this->newPerson());
        $this->get(route('account.safe_deals.photo', [$deal->number, $photo]))->assertNotFound();
        $this->get(route('account.safe_deals.show', $deal->number))->assertNotFound();

        // A week without "I have it": the buyer and the admins hear it, no money moves.
        $this->travel(8)->days();
        $this->assertSame(1, SafeDeals::run()['still']);
        $this->assertSame(0, SafeDeals::run()['still']);
        $this->assertSame(SafeDeal::SENT, $deal->refresh()->state);
        $deal = $this->good($this->asker, $deal, 'got');

        // The hours are over, but nobody was reminded: first the word, then twelve hours more.
        $this->travel(49)->hours();
        $this->assertSame([1, 0], array_values(array_intersect_key(SafeDeals::run(), ['reminded' => 1, 'done' => 1])));
        $this->assertSame(SafeDeal::LOOKING, $deal->refresh()->state);
        $this->travel(13)->hours();
        $this->assertSame(1, SafeDeals::run()['done']);
        $this->assertSame([SafeDeal::DONE, 'done_silent'], [$deal->refresh()->state, $deal->steps()->pluck('what')->last()]);
        $this->assertMoneyFits();
    }

    public function test_the_code_is_locked_after_wrong_tries_and_a_new_one_helps(): void
    {
        $this->openDeals();
        $deal = $this->paid();
        $wrong = $deal->code === '9999' ? '8888' : '9999';

        for ($i = 0; $i < 5; $i++) {
            $this->press($this->person, $deal, 'hand', ['code' => $wrong])->assertSessionHasErrors('code');
        }

        $this->press($this->person, $deal, 'hand', ['code' => $deal->code])->assertSessionHasErrors(['code' => __('safe_deals.errors.code_locked')]);
        $old = $deal->code;
        $this->press($this->person, $deal, 'code')->assertSessionHasErrors('deal');
        $deal = $this->good($this->asker, $deal, 'code');
        $this->assertNotSame($old, $deal->code);
        $this->assertSame(SafeDeal::LOOKING, $this->good($this->person, $deal, 'hand', ['code' => $deal->code])->state);
    }

    public function test_only_one_deal_has_the_ad_and_the_ad_stands_still_meanwhile(): void
    {
        $this->openDeals();
        $ad = $this->liveAd();
        $third = $this->newPerson(['name' => 'সালাম', 'mobile' => '+8801755667799']);
        $first = $this->asked($ad);
        $second = $this->asked($ad, $third);
        $this->asks($ad)->assertSessionHasErrors('deal');
        $this->agreed(deal: $first);
        $this->assertSame([SafeDeal::OFF, 'taken'], [$second->refresh()->state, $second->end_reason]);
        $this->asks($ad, $third)->assertSessionHasErrors('deal');
        $this->get(route('ads.show', $ad->slug))->assertSee('আরেকজনের সাথে লেনদেন চলছে');

        $this->as($this->person);

        foreach (['change' => [], 'close' => [], 'sold' => ['price' => '15000']] as $what => $data) {
            $this->post(route('account.ads.'.$what, $ad), $data);
            $this->assertSame(Ad::LIVE, $ad->refresh()->state, $what);
        }

        // It falls through: the ad is free, and somebody else can ask.
        $deal = $this->good($this->person, $first->refresh(), 'off');
        $this->assertSame([SafeDeal::OFF, 'seller_off'], [$deal->state, $deal->end_reason]);
        $this->assertNull($ad->refresh()->reserved_at);
        $this->assertSame(SafeDeal::ASKED, $this->asked($ad, $third)->state);
        $this->as($this->person);
        $this->post(route('account.ads.close', $ad))->assertSessionHasNoErrors();
        $this->assertSame(0, SafeDeal::query()->running()->count());
        $this->assertMoneyFits();
    }

    public function test_calling_off_gives_all_back_and_late_money_goes_back_too(): void
    {
        $this->openDeals();
        $deal = $this->paid();
        $deal = $this->good($this->asker, $deal, 'off');
        $this->assertSame([SafeDeal::OFF, 'buyer_off', 'closed', 1800000], [$deal->state, $deal->end_reason, $deal->hold->state, $this->backs($deal)]);
        $this->assertNull($deal->payout);
        $this->as($this->asker);
        $this->whole($this->get(route('account.safe_deals.show', $deal->number)))->assertSee('ফেরত যাবে')->assertSee('লেনদেন বাতিল');
        $this->assertMoneyFits();

        // Called off while the buyer is at the payment company.
        $next = $this->agreed(deal: $this->asked($deal->ad));
        $payment = $this->begun($next);
        $this->good($this->person, $next, 'off');
        TestGateway::say($payment, Outcome::PAID, txn: 'TLATE1');
        $this->get(route('shop.pay.back', $payment->getKey()));
        $this->assertSame([SafeDeal::OFF, 1800000], [$next->refresh()->state, $this->backs($next)]);
        $this->assertNull($next->hold);
        $this->assertMoneyFits();
    }

    public function test_days_that_are_over_end_it_and_money_somebody_just_paid_counts(): void
    {
        $this->openDeals();
        $deal = $this->asked();
        $this->travel(25)->hours();
        $this->press($this->person, $deal, 'agree', ['way' => 'person', 'way_words' => self::WORDS, 'read' => '1'])->assertSessionHasErrors('deal');
        $this->assertSame(1, SafeDeals::run()['no_answer']);
        $this->assertSame('no_answer', $deal->refresh()->end_reason);

        $deal = $this->agreed(deal: $this->asked($deal->ad));
        $this->travel(25)->hours();
        $this->press($this->asker, $deal, 'pay', ['gateway' => 'test'])->assertSessionHasErrors('deal');
        $this->assertSame(1, SafeDeals::run()['not_paid']);

        // Paid in the last minute, the browser never came back: the job asks first.
        $deal = $this->agreed(deal: $this->asked($deal->ad));
        $payment = $this->begun($deal);
        TestGateway::say($payment, Outcome::PAID);
        $this->travel(25)->hours();
        $this->assertSame(0, SafeDeals::run()['not_paid']);
        $this->assertSame(SafeDeal::PAID, $deal->refresh()->state);

        // Not handed over: a word before, then all goes back.
        $this->travel(61)->hours();
        $this->assertSame(1, SafeDeals::run()['reminded']);
        $this->travel(12)->hours();
        $this->assertSame(1, SafeDeals::run()['not_handed']);
        $this->assertSame([SafeDeal::OFF, 'not_handed', 1800000], [$deal->refresh()->state, $deal->end_reason, $this->backs($deal)]);
        $this->assertNull($deal->ad->refresh()->reserved_at);
        $this->assertMoneyFits();
    }

    public function test_the_same_form_and_two_presses_do_it_once(): void
    {
        $this->openDeals();
        $ad = $this->liveAd();
        $key = (string) Str::uuid7();
        $this->asks($ad, over: ['form_key' => $key])->assertSessionHasNoErrors();
        $this->asks($ad, over: ['form_key' => $key])->assertSessionHasNoErrors();
        $deal = SafeDeal::query()->sole();
        $deal = $this->agreed(deal: $deal);
        $this->press($this->person, $deal, 'agree', ['way' => 'courier', 'way_words' => self::WORDS, 'read' => '1'])->assertSessionHasErrors('deal');

        // Paying pressed twice goes to the same page; paid twice all the same: once is kept, once goes back.
        $one = $this->begun($deal);
        $this->assertSame((string) $one->getKey(), (string) $this->begun($deal)->getKey());
        $this->travel(3)->minutes();
        $two = $this->begun($deal);
        $this->assertNotSame((string) $one->getKey(), (string) $two->getKey());

        foreach ([$one, $two] as $payment) {
            TestGateway::say($payment, Outcome::PAID);
            $this->get(route('shop.pay.back', $payment->getKey()));
            $this->get(route('shop.pay.back', $payment->getKey()));
        }

        $this->assertSame([SafeDeal::PAID, 1800000, 1], [$deal->refresh()->state, $this->backs($deal), DB::table('safe_deal_holds')->count()]);
        $this->assertMoneyFits();
        $deal = $this->good($this->person, $deal, 'hand', ['code' => $deal->code]);
        $this->good($this->asker, $deal, 'good');
        $this->press($this->asker, $deal, 'good')->assertSessionHasErrors('deal');
        $this->assertSame(1, DB::table('safe_deal_payouts')->count());
        $this->assertMoneyFits();
    }

    public function test_which_ads_and_people_can_have_one(): void
    {
        $this->openDeals();
        $ad = $this->liveAd();
        $this->as($this->asker);
        $ask = fn () => str_contains((string) $this->get(route('ads.show', $ad->slug))->assertOk()->getContent(), 'id="safe_deal"');
        $this->assertTrue($ask());
        $moved = [
            'price' => ['price_paisa' => 40000], 'dear' => ['price_paisa' => 5000100], 'category' => ['ad_category_id' => $this->kind('cars')->getKey()], 'animals' => ['ad_category_id' => $this->kind('animals')->getKey()], 'from' => ['price_type' => 'from'],
        ];

        foreach ($moved as $what => $columns) {
            $was = array_intersect_key($ad->getAttributes(), $columns);
            $ad->forceFill($columns)->save();
            $this->assertFalse($ask(), $what);
            $this->asks($ad)->assertSessionHasErrors('deal');
            $this->get(route('account.safe_deals.create', $ad->getKey()))->assertNotFound();
            $ad->forceFill($was)->save();
        }

        DB::table('identity_checks')->delete();
        $this->assertFalse($ask());
        SafeDealSettings::fake(['on' => true, 'min_taka' => 500, 'max_taka' => 50000, 'verified' => false]);
        $this->assertTrue($ask());
        $this->person->forceFill(['is_minor' => true])->save();
        $this->assertFalse($ask());
        $this->person->forceFill(['is_minor' => false])->save();
        $this->asker->forceFill(['is_minor' => true])->save();
        $this->assertFalse($ask());
        $this->asks($ad)->assertSessionHasErrors('deal');
        $this->asker->forceFill(['is_minor' => false, 'mobile_verified_at' => null])->save();
        $this->as($this->asker->fresh());
        $this->post(route('account.safe_deals.store', $ad->getKey()), ['form_key' => (string) Str::uuid7(), 'read' => '1'])->assertRedirect();
        $this->assertSame(0, SafeDeal::query()->count());
        $this->as($this->person);
        $this->assertFalse($ask());
    }

    public function test_the_price_they_agreed_on_in_the_talk_counts(): void
    {
        $this->openDeals();
        $ad = $this->liveAd(['negotiable' => true]);
        $this->as($this->asker);
        $this->post(route('ads.offer', $ad->getKey()), ['price' => '১৬,৫০০'])->assertSessionHasNoErrors();
        $chat = AdChat::query()->sole();
        $this->as($this->person);
        $this->post(route('account.ad_chats.answer', $chat), ['answer' => 'yes'])->assertSessionHasNoErrors();
        $this->as($this->asker);
        $this->get(route('ads.show', $ad->slug))->assertSee('৳১৬,৫০০ দামে নিরাপদ লেনদেন চান');
        $deal = $this->asked($ad);
        $this->assertSame([1650000, (string) $chat->getKey()], [$deal->price_paisa, (string) $deal->ad_chat_id]);
        $this->assertNotNull($deal->ad_offer_id);

        // "Send money first" beside a deal: the warning is harder.
        $this->as($this->person);
        $this->post(route('account.ad_chats.write', $chat), ['body' => 'আগে বিকাশে টাকা পাঠান, পরে জিনিস।'])->assertSessionHasNoErrors();
        $this->as($this->asker);
        $this->whole($this->get(route('account.ad_chats.show', $chat)))->assertSee('সাবধান! আপনাদের একটা নিরাপদ লেনদেন চলছে');
        $this->as($this->person);
        $this->get(route('account.ad_chats.show', $chat))->assertDontSee('সাবধান! আপনাদের একটা নিরাপদ লেনদেন চলছে');

        // The deal of the two is looked up once, however many such messages stand there.
        $asked = function () use ($chat): int {
            $this->as($this->asker);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('account.ad_chats.show', $chat))->assertOk();
            DB::disableQueryLog();

            return collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], 'from "safe_deals"'))->count();
        };
        $one = $asked();
        $this->as($this->person);
        $this->post(route('account.ad_chats.write', $chat), ['body' => 'বিকাশে টাকা পাঠান, তারপর কোড বলুন।'])->assertSessionHasNoErrors();
        $this->assertSame($one, $asked());
    }

    /** M26.04 (batch 49). */
    public function test_a_deal_waits_until_both_were_asked_about_their_age(): void
    {
        $this->openDeals();
        $ad = $this->liveAd();
        $this->as($this->asker);
        $ask = fn () => str_contains((string) $this->get(route('ads.show', $ad->slug))->assertOk()->getContent(), 'id="safe_deal"');
        $this->assertTrue($ask());
        $this->person->forceFill(['age_asked_at' => null])->save();
        $this->assertFalse($ask());
        $this->asks($ad)->assertSessionHasErrors(['deal' => __('safe_deals.errors.seller_age')]);
        $this->person->forceFill(['age_asked_at' => now()])->save();
        $this->asker->forceFill(['age_asked_at' => null])->save();
        $this->as($this->asker);
        $this->assertTrue($ask());
        $this->asks($ad)->assertSessionHasErrors('deal');
        $this->assertSame('buyer_age', \App\Modules\SafeDeals\Support\SafeDealAds::whyNotBuyer($this->asker));
        $this->assertSame(0, SafeDeal::query()->count());
    }
}
