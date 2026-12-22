<?php

namespace App\Modules\AdChats\Tests;

use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdOffer;
use App\Modules\AdChats\Support\AdChatBlocks;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdStats;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.05 Naming a price for an ad: Bangla digits, one at a time, the answers, and that a yes is no sale. Added by hand (batch 20). */
class AdOfferTest extends TestCase
{
    use AdChatTestSetup;

    private function offer(Ad $ad, string $price)
    {
        return $this->post(route('ads.offer', $ad->getKey()), ['price' => $price]);
    }

    private function answer(AdChat $chat, string $answer, ?string $other = null)
    {
        return $this->post(route('account.ad_chats.answer', $chat), ['answer' => $answer, 'other' => $other]);
    }

    public function test_a_price_is_named_and_answered(): void
    {
        $ad = $this->liveAd();
        $this->as($this->asker);
        foreach (['' => 'price', '০' => 'price', '-5' => 'price', '১৫০০০.৫০' => 'price', 'abc' => 'price', '১৮,০০১' => 'price'] as $bad => $field) {
            $this->offer($ad, (string) $bad)->assertSessionHasErrors($field);
        }
        $this->assertSame(0, AdChat::query()->count());
        $this->offer($ad, '১৫,০০০')->assertSessionHasNoErrors()->assertRedirect(route('account.ad_chats.show', $chat = AdChat::query()->sole()).'#last');
        $this->assertSame([1500000, 'open'], [AdOffer::query()->sole()->price_paisa, AdOffer::query()->sole()->state]);
        $this->assertSame(1, AdStats::sums([(string) $ad->getKey()])[(string) $ad->getKey()]['offers']);
        $this->offer($ad, '15000')->assertSessionHasErrors('price');

        // A new one takes the place of the last; no amount in the notice.
        $this->offer($ad, '১৬০০০')->assertSessionHasNoErrors();
        $this->assertSame(['open', 'replaced'], AdOffer::query()->orderByDesc('price_paisa')->pluck('state')->all());
        $this->assertSame(2, $this->heard((string) $this->person->id, 'ad.for_poster'));
        $this->assertStringNotContainsString('১৬,০০০', (string) DB::table('notifications')->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->answer($chat, 'yes')->assertSessionHasErrors('offer');

        $this->as($this->person);
        $this->assertNoNumber($this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('৳১৬,০০০ দাম দিয়েছেন করিম শেখ')->assertSee('অন্য দাম বলুন'));
        $this->answer($chat, 'maybe')->assertSessionHasErrors('answer');
        $this->answer($chat, 'other')->assertSessionHasErrors('other');
        $this->answer($chat, 'other', '১৬০০০')->assertSessionHasErrors('other');
        $this->answer($chat, 'other', '১৯০০০')->assertSessionHasErrors('other');
        $this->answer($chat, 'other', '১৭,০০০')->assertSessionHasNoErrors();
        $this->answer($chat, 'yes')->assertSessionHasErrors('offer');

        $this->as($this->asker);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('বিজ্ঞাপনদাতা ৳১৭,০০০ চান। নেবেন?');
        $this->post(route('account.ad_chats.agree', $chat))->assertSessionHasNoErrors();
        foreach ([$this->asker, $this->person] as $who) {
            $this->as($who);
            $this->get(route('account.ad_chats.show', $chat))->assertSee('আপনারা ৳১৭,০০০ দামে একমত হয়েছেন।')->assertSee('এটা এখনো বিক্রি নয়।');
        }

        // Nothing was sold: the ad is as it was.
        $this->assertSame([Ad::LIVE, null], [$ad->refresh()->state, $ad->sold_at]);
        $this->assertSame(['offer', 'offer', 'offer_other', 'offer_agreed'], $chat->messages()->pluck('what')->all());
    }

    public function test_no_and_taking_back_and_so_many_a_day(): void
    {
        config(['hisabdali.ad_chats.offers_per_day' => 2]);
        $ad = $this->liveAd();
        $this->as($this->asker);
        $this->offer($ad, '10000');
        $chat = AdChat::query()->sole();
        $this->as($this->person);
        $this->answer($chat, 'no')->assertSessionHasNoErrors();
        $this->as($this->asker);
        $this->get(route('account.ad_chats.show', $chat))->assertSee('৳১০,০০০ দামে বিজ্ঞাপনদাতা রাজি হননি।');
        $this->post(route('account.ad_chats.agree', $chat))->assertSessionHasErrors('offer');
        $this->offer($ad, '12000')->assertSessionHasNoErrors();
        // Taking it back works also when the two cannot write any more.
        AdChatBlocks::block((string) $this->asker->id, (string) $this->person->id);
        $this->post(route('account.ad_chats.take_back', $chat))->assertSessionHasNoErrors();
        AdChatBlocks::unblock((string) $this->asker->id, (string) $this->person->id);
        $this->assertSame(['no', 'back'], AdOffer::query()->orderBy('price_paisa')->pluck('state')->all());
        $this->offer($ad, '13000')->assertSessionHasErrors('price');
        $this->travel(25)->hours();
        $this->offer($ad, '13000')->assertSessionHasNoErrors();
    }

    public function test_a_fixed_price_is_only_talked_about_by_message(): void
    {
        $ad = $this->liveAd(['negotiable' => false]);
        $this->as($this->asker);
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertDontSee(route('ads.offer', $ad->getKey()), false)->assertSee(route('account.ad_chats.create', $ad->getKey()), false);
        $this->offer($ad, '15000')->assertSessionHasErrors('price');
        $ad->forceFill(['negotiable' => true, 'price_type' => 'from'])->save();
        $this->offer($ad, '২৫০০০')->assertSessionHasNoErrors();
    }

    public function test_offers_work_while_messages_are_off(): void
    {
        $ad = $this->liveAd();
        AdSettings::fake(['chat_on' => 0]);
        $this->as($this->asker);
        $this->offer($ad, '15000')->assertSessionHasNoErrors();
        $chat = AdChat::query()->sole();
        $this->as($this->person);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('মেসেজ এখন বন্ধ আছে।')->assertDontSee('name="body"', false);
        $this->answer($chat, 'yes')->assertSessionHasNoErrors();
        $this->assertSame('yes', AdOffer::query()->sole()->state);
    }
}
