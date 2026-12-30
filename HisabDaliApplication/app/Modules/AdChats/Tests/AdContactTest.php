<?php

namespace App\Modules\AdChats\Tests;

use App\Modules\AdChats\Models\AdCall;
use App\Modules\AdChats\Models\AdLook;
use App\Modules\AdChats\Models\AdSave;
use App\Modules\AdChats\Support\AdCalls;
use App\Modules\AdChats\Support\AdChatBlocks;
use App\Modules\AdChats\Support\AdChatException;
use App\Modules\AdChats\Support\AdChats;
use App\Modules\AdChats\Support\AdContacts;
use App\Modules\AdChats\Support\SavedAds;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdStats;
use Tests\TestCase;

/** M80.05 The number after a press, WhatsApp, call me back and saved ads, and who may not. Added by hand (batch 20). */
class AdContactTest extends TestCase
{
    use AdChatTestSetup;

    private function sums(Ad $ad): array
    {
        return AdStats::sums([(string) $ad->getKey()])[(string) $ad->getKey()];
    }

    public function test_a_visitor_logs_in_proves_the_number_and_comes_back_to_the_ad(): void
    {
        $ad = $this->liveAd();
        $page = route('ads.show', $ad->slug);
        $this->signedOut();
        $html = $this->get($page)->assertOk()->assertSee('নম্বর দেখুন')->assertSee(route('ads.contact', $ad->getKey()), false)->assertDontSee(route('ads.number', $ad->getKey()), false);
        $this->assertNoNumber($html);
        foreach (['number', 'whatsapp', 'offer', 'call', 'keep'] as $name) {
            $this->post(route('ads.'.$name, $ad->getKey()))->assertRedirect(route('login'));
        }

        $this->get(route('ads.contact', $ad->getKey()))->assertRedirect(route('login'));
        $this->assertSame(route('ads.contact', $ad->getKey()), session('url.intended'));

        $new = $this->newPerson(['mobile' => '+8801911111111', 'mobile_verified_at' => null]);
        $this->as($new);
        $this->assertSame('prove', AdContacts::whyNot($new, $ad));
        $this->get(route('ads.contact', $ad->getKey()))->assertRedirect(route('mobile.prove'));
        $this->assertSame(route('ads.contact', $ad->getKey()), session('url.intended'));
        $this->post(route('ads.number', $ad->getKey()))->assertRedirect(route('mobile.prove'));
        $this->assertNoNumber($this->get($page)->assertOk());
        $new->forceFill(['mobile_verified_at' => now()])->save();
        $this->as($new->refresh());
        $this->get(route('ads.contact', $ad->getKey()))->assertRedirect($page.'#contact');
        $this->assertSame(0, AdLook::query()->count());
    }

    public function test_the_number_stands_there_once_after_a_press_and_is_written_down(): void
    {
        $ad = $this->liveAd();
        $page = route('ads.show', $ad->slug);
        $this->as($this->asker);
        $this->assertNoNumber($this->get($page)->assertOk()->assertSee(route('ads.number', $ad->getKey()), false));
        $this->post(route('ads.number', $ad->getKey()))->assertSessionHasNoErrors()->assertRedirect($page.'#contact');
        $this->get($page)->assertOk()->assertSee('০১৮১২৩৪৫৬৭৯')->assertSee('tel:+8801812345679', false);
        $this->assertNoNumber($this->get($page));
        $this->post(route('ads.number', $ad->getKey()));

        // Every look is kept, one person counts once a day; the poster reads a figure and nobody's name.
        $this->assertSame([2, 1], [AdLook::query()->where('user_id', $this->asker->id)->count(), $this->sums($ad)['numbers']]);
        $this->as($this->person);
        $this->get(route('account.ads.show', $ad->getKey()))->assertOk()->assertDontSee('করিম শেখ');
    }

    public function test_so_many_numbers_a_day_and_never_one_that_is_not_to_be_shown(): void
    {
        AdSettings::fake(['numbers_per_day' => 1, 'free_electronics' => 50, 'free_other' => 50]);
        $first = $this->liveAd();
        $second = $this->liveAd(picture: 2);
        $only = $this->liveAd(['contact_mode' => 'chat', 'contact_mobile' => null, 'whatsapp' => false], 3);
        $this->as($this->asker);
        $this->post(route('ads.number', $first->getKey()))->assertSessionHasNoErrors();
        $this->post(route('ads.number', $second->getKey()))->assertSessionHasErrors('contact');
        $this->assertNoNumber($this->followingRedirects()->post(route('ads.number', $second->getKey()))->assertOk()->assertSee('দিনে সর্বোচ্চ ১টা'));
        $this->withoutFollowing()->post(route('ads.number', $first->getKey()))->assertSessionHasNoErrors();
        $this->travel(25)->hours();
        $this->post(route('ads.number', $second->getKey()))->assertSessionHasNoErrors();

        $this->travelBack();
        $this->post(route('ads.number', $only->getKey()))->assertSessionHasErrors('contact');
        $this->post(route('ads.call', $only->getKey()), ['time' => 'any'])->assertSessionHasErrors('contact');
        $this->get(route('ads.show', $only->slug))->assertOk()->assertDontSee(route('ads.number', $only->getKey()), false)->assertSee('শুধু মেসেজে কথা বলতে চান');
    }

    private function withoutFollowing(): static
    {
        $this->followRedirects = false;

        return $this;
    }

    public function test_whatsapp_only_when_the_poster_ticked_it(): void
    {
        $ad = $this->liveAd();
        $this->as($this->asker);
        $to = (string) $this->post(route('ads.whatsapp', $ad->getKey()))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/8801812345679?text=', $to);
        $this->assertSame('whatsapp', AdLook::query()->sole()->kind);
        $ad->forceFill(['whatsapp' => false])->save();
        $this->post(route('ads.whatsapp', $ad->getKey()))->assertSessionHasErrors('contact');
        $this->get(route('ads.show', $ad->slug))->assertDontSee(route('ads.whatsapp', $ad->getKey()), false);
    }

    public function test_who_cannot_get_in_touch(): void
    {
        $ad = $this->liveAd();
        $why = fn () => AdContacts::whyNot($this->asker->refresh(), $ad->refresh());
        $this->assertSame([null, 'own', 'login'], [$why(), AdContacts::whyNot($this->person, $ad), AdContacts::whyNot(null, $ad)]);
        $this->as($this->person);
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertDontSee(route('ads.number', $ad->getKey()), false)->assertDontSee('id="contact"', false);

        $ban = $this->ban($this->asker);
        $this->assertSame('banned', $why());
        $this->as($this->asker);
        $this->post(route('ads.number', $ad->getKey()))->assertSessionHasErrors('contact');
        $this->writeTo($ad)->assertSessionHasErrors('body');
        $this->assertNoNumber($this->get(route('ads.show', $ad->slug))->assertOk());
        $ban->delete();

        AdChatBlocks::block((string) $this->asker->id, (string) $this->person->id);
        $this->assertSame('blocked', $why());
        $this->get(route('ads.show', $ad->slug))->assertSee('এই মানুষ এখন আপনার মেসেজ বা কল নিচ্ছেন না।')->assertDontSee(route('ads.number', $ad->getKey()), false);
        $this->post(route('ads.offer', $ad->getKey()), ['price' => '15000'])->assertSessionHasErrors('contact');
        AdChatBlocks::unblock((string) $this->asker->id, (string) $this->person->id);

        $this->asker->forceFill(['is_minor' => true])->save();
        $this->assertSame('minor', $why());
        $this->asker->forceFill(['is_minor' => false])->save();

        // Held, over or in review: gone for everybody, and nothing of it is told.
        foreach ([['held_at' => now(), 'held_why' => 'reports'], ['held_at' => null, 'state' => Ad::REVIEW], ['state' => Ad::LIVE, 'expires_at' => now()->subDay()]] as $columns) {
            $ad->forceFill($columns)->save();
            $this->assertSame('gone', $why());
            $this->post(route('ads.number', $ad->getKey()))->assertRedirect(route('ads.index'));
            $this->get(route('ads.contact', $ad->getKey()))->assertRedirect(route('ads.index'));
            $this->get(route('account.ad_chats.create', $ad->getKey()))->assertRedirect(route('ads.index'));
        }
        $this->assertSame(0, AdLook::query()->count());
    }

    public function test_call_me_back(): void
    {
        $ad = $this->liveAd();
        $this->as($this->asker);
        $this->post(route('ads.call', $ad->getKey()), ['time' => 'midnight'])->assertSessionHasErrors('time');
        $this->post(route('ads.call', $ad->getKey()), ['time' => 'evening'])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->post(route('ads.call', $ad->getKey()), ['time' => 'any'])->assertSessionHasErrors('contact');
        $this->assertSame([1, 1], [$this->heard((string) $this->person->id, 'ad.for_poster'), $this->sums($ad)['calls']]);
        $this->assertStringNotContainsString('1755667788', (string) \DB::table('notifications')->get()->toJson());
        $this->assertNoNumber($this->get(route('ads.show', $ad->slug))->assertOk()->assertSee('আপনি কল চেয়েছেন'));
        $call = AdCall::query()->sole();

        // Only this poster sees the number, and only until it is done.
        $this->post(route('account.ad_calls.done', $call))->assertNotFound();
        $this->get(route('account.ad_calls.index'))->assertOk()->assertDontSee('করিম শেখ');
        $this->as($this->person);
        $this->get(route('account.ad_chats.index'))->assertOk()->assertSee('কল চেয়েছেন (১)');
        $this->get(route('account.ad_calls.index'))->assertOk()->assertSee('করিম শেখ')->assertSee('০১৭৫৫৬৬৭৭৮৮')->assertSee('সন্ধ্যায়');
        $ban = $this->ban($this->person);
        $this->assertNoNumber($this->get(route('account.ad_calls.index'))->assertOk());
        $ban->delete();
        $this->post(route('account.ad_calls.done', $call))->assertRedirect(route('account.ad_calls.index'));
        $this->assertNoNumber($this->get(route('account.ad_calls.index'))->assertOk()->assertSee('করিম শেখ'));

        // Taken back by the asker, forgotten after call_days, ended by a block.
        $this->as($this->asker);
        $ask = fn () => $this->post(route('ads.call', $ad->getKey()), ['time' => 'any'])->assertSessionHasNoErrors();
        $ask();
        $this->delete(route('ads.call.back', $ad->getKey()))->assertSessionHas('status');
        $ask();
        $this->travel(15)->days();
        AdChats::run();
        $this->travelBack();
        $this->assertSame(['asker', 'poster', 'system'], AdCall::query()->pluck('done_by')->sort()->values()->all());
        $ask();
        $this->as($this->person);
        $this->post(route('account.ad_calls.block', AdCall::query()->waiting()->sole()))->assertSessionHas('status');
        $this->assertSame(0, AdCalls::waitingFor($this->person));
        $this->assertSame('blocked', AdContacts::whyNot($this->asker, $ad));
        $this->get(route('account.ad_chats.index'))->assertOk()->assertSee('যাঁদের ব্লক করেছেন')->assertSee('করিম শেখ');
        $this->post(route('account.ad_chats.unblock', AdChatBlocks::of($this->person)->sole()))->assertSessionHas('status');
        $this->assertNull(AdContacts::whyNot($this->asker, $ad));
    }

    public function test_the_switches_of_the_admin(): void
    {
        $ad = $this->liveAd();
        AdSettings::fake(['chat_on' => 0, 'offers_on' => 0, 'calls_on' => 0]);
        $this->as($this->asker);
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee(route('ads.number', $ad->getKey()), false)
            ->assertDontSee(route('account.ad_chats.create', $ad->getKey()), false)->assertDontSee(route('ads.offer', $ad->getKey()), false)->assertDontSee(route('ads.call', $ad->getKey()), false);
        $this->writeTo($ad)->assertSessionHasErrors('body');
        $this->post(route('ads.offer', $ad->getKey()), ['price' => '15000'])->assertSessionHasErrors('price');
        $this->post(route('ads.call', $ad->getKey()), ['time' => 'any'])->assertSessionHasErrors('contact');
        $this->expectException(AdChatException::class);
        AdChats::start($this->asker, (string) $ad->getKey(), 'আছে?', []);
    }

    public function test_saved_ads_also_say_when_one_is_gone(): void
    {
        $ad = $this->liveAd();
        $this->as($this->asker);
        $from = route('ads.show', $ad->slug);
        $this->from($from)->post(route('ads.keep', $ad->getKey()))->assertRedirect($from)->assertSessionHas('status', 'বিজ্ঞাপনটা সংরক্ষণ করা হয়েছে।');
        $this->get($from)->assertSee('সংরক্ষণ করা আছে');
        $this->assertSame([1, 1], [SavedAds::count($this->asker), $this->sums($ad)['saves']]);
        $this->assertNoNumber($this->get(route('account.saved_ads'))->assertOk()->assertSee($ad->title)->assertSee('৳১৮,০০০'));

        // The title of the day it was saved; what the poster writes later is not public yet.
        $title = $ad->title;
        $ad->forceFill(['state' => Ad::DRAFT, 'live_at' => null, 'title' => 'গোপন নতুন শিরোনাম'])->save();
        $this->get(route('account.saved_ads'))->assertSee($title)->assertSee('বিজ্ঞাপনটা এখন আর নেই')->assertDontSee('গোপন নতুন শিরোনাম');
        $ad->forceFill(['state' => Ad::SOLD, 'sold_at' => now()])->save();
        $this->get(route('account.saved_ads'))->assertSee('বিক্রি হয়ে গেছে');
        $this->post(route('ads.keep', $ad->getKey()))->assertSessionHas('status', 'বিজ্ঞাপনটা তালিকা থেকে বাদ দেওয়া হয়েছে।');
        $this->post(route('ads.keep', $ad->getKey()))->assertSessionHasErrors('save');
        $this->get(route('account.saved_ads'))->assertDontSee($title);

        $ad->forceFill(['state' => Ad::LIVE, 'live_at' => now(), 'title' => $title])->save();
        config(['hisabdali.ad_chats.saves_max' => 0]);
        $this->post(route('ads.keep', $ad->getKey()))->assertSessionHasErrors('save');
        $this->as($this->person);
        $this->post(route('ads.keep', $ad->getKey()))->assertSessionHasErrors('save');
        $this->assertSame(0, AdSave::query()->count());
    }

    /** M26.04 (batch 49). */
    public function test_somebody_whose_age_nobody_asked_is_asked_before_the_number_shows(): void
    {
        $ad = $this->liveAd();
        $this->asker->forceFill(['age_asked_at' => null])->save();
        $this->as($this->asker);
        $this->assertSame('age', AdContacts::whyNot($this->asker, $ad));
        $this->assertNoNumber($this->get(route('ads.show', $ad->slug))->assertOk()->assertSee(route('ads.contact', $ad->getKey()), false));
        $this->post(route('ads.number', $ad->getKey()))->assertSessionHasErrors(['contact' => __('ad_chat.errors.age')]);
        // The page of the ad shows the refusal; then the button leads to the question and back to the ad.
        $this->get(route('ads.show', $ad->slug))->assertOk();
        $this->get(route('ads.contact', $ad->getKey()))->assertRedirect(route('account.ask.show'));
        $this->post(route('account.ask.store'), ['is_minor' => '0'])->assertRedirect(route('ads.contact', $ad->getKey()));
        $this->as($this->asker->refresh());
        $this->assertNull(AdContacts::whyNot($this->asker, $ad));
    }
}
