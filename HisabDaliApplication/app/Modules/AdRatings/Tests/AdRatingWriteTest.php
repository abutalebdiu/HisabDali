<?php

namespace App\Modules\AdRatings\Tests;

use App\Models\Business;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Support\AdChatBlocks;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Models\AdRatingAsk;
use App\Modules\AdRatings\Models\AdRatingVersion;
use App\Modules\AdRatings\Support\AdRatings;
use App\Modules\AdRatings\Support\AdRatingSums;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Sellers\Models\ModerationRule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.15 Who may say something about a poster, once and for how long, what may stand in it, the buyer named at "sold", and what everybody sees. Added by hand (batch 24). */
class AdRatingWriteTest extends TestCase
{
    use AdRatingTestSetup;

    public function test_only_after_the_poster_answered_and_once(): void
    {
        $ad = $this->liveAd();
        $chat = $this->talk($ad);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertDontSee('মতামত দিন');
        $this->get(route('account.ad_ratings.write', $chat))->assertOk()->assertSee('উত্তর দিলে বা দামে একমত হলে');
        $this->rate($chat)->assertSessionHasErrors('rating');
        // Writing again alone makes no right.
        $this->post(route('account.ad_chats.write', $chat), ['body' => 'ভাই?'])->assertSessionHasNoErrors();
        $this->rate($chat)->assertSessionHasErrors('rating');

        $this->as($this->person);
        $this->post(route('account.ad_chats.write', $chat), ['body' => 'জি, আছে।']);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertDontSee('মতামত দিন');
        $this->get(route('account.ad_ratings.write', $chat))->assertNotFound();
        $this->rate($chat)->assertNotFound();

        $this->as($this->asker);
        $this->get(route('account.ad_chats.show', $chat))->assertOk()->assertSee('মতামত দিন');
        $this->get(route('account.ad_ratings.index'))->assertOk()->assertSee('এখন মতামত দিতে পারেন');
        $this->assertNoNumber($this->get(route('account.ad_ratings.write', $chat))->assertOk()->assertSee('রহিম মিয়া কেমন ছিলেন?'));
        foreach ([['stars' => ''], ['stars' => '6'], ['stars' => '০'], ['stars' => 'x'], ['stars' => '৪', 'words' => ['came' => 'maybe']], ['stars' => '৪', 'body' => str_repeat('ক', 301)]] as $bad) {
            $this->rate($chat, $bad)->assertSessionHasErrors();
        }
        $this->rate($chat)->assertSessionHasNoErrors()->assertRedirect(route('account.ad_ratings.index', ['about' => 'given']));
        $rating = AdRating::query()->sole();
        $this->assertEquals([4, 'chat', 'করিম', 'dhaka', ['came' => true, 'as_written' => false]], [$rating->stars, $rating->basis, $rating->shown_name, $rating->district, $rating->words]);
        $this->assertSame([1, 4], [AdRatingSums::of((string) $this->person->id)->ratings, AdRatingSums::of((string) $this->person->id)->stars]);
        $told = DB::table('notifications')->where('user_id', $this->person->id)->where('title', 'আপনাকে নিয়ে নতুন মতামত')->where('channel', 'in_app')->sole();
        $this->assertStringNotContainsString('কথা রেখেছেন', $told->body);

        // The same person and ad again is a change; the database knows it too.
        $this->rate($chat, ['stars' => '২', 'body' => ''])->assertSessionHasNoErrors();
        $this->assertSame([1, 2, 1, 4], [AdRating::query()->count(), $rating->refresh()->stars, AdRatingVersion::query()->count(), AdRatingVersion::query()->sole()->stars]);
        $this->rate($chat, ['stars' => '2', 'body' => ''])->assertSessionHasNoErrors();
        $this->assertSame(1, AdRatingVersion::query()->count());
        $this->travel(8)->days();
        $this->rate($chat, ['stars' => 5])->assertSessionHasErrors('rating');
        $this->get(route('account.ad_ratings.write', $chat))->assertOk()->assertDontSee('মতামত বদলান');
        $this->assertSame(2, $rating->refresh()->stars);
        $this->expectException(QueryException::class);
        DB::table('ad_ratings')->insert(['id' => fake()->uuid(), 'basis' => 'chat'] + (array) DB::table('ad_ratings')->first());
    }

    public function test_an_agreed_price_is_enough_and_the_days_run_out(): void
    {
        $ad = $this->liveAd();
        $this->as($this->asker);
        $this->post(route('ads.offer', $ad->getKey()), ['price' => '১৫০০০'])->assertSessionHasNoErrors();
        $chat = AdChat::query()->sole();
        $this->rate($chat)->assertSessionHasErrors('rating');
        $this->as($this->person);
        $this->post(route('account.ad_chats.answer', $chat), ['answer' => 'yes'])->assertSessionHasNoErrors();
        $this->as($this->asker);
        $this->travel(61)->days();
        $this->rate($chat)->assertSessionHasErrors(['rating' => 'শেষ কথা বা কেনাবেচার ৬০ দিন পর আর মতামত দেওয়া যায় না।']);
        $this->get(route('account.ad_ratings.index'))->assertOk()->assertDontSee('এখন মতামত দিতে পারেন');
        $this->travel(-3)->days();
        $this->rate($chat)->assertSessionHasNoErrors();
        $this->assertSame('offer', AdRating::query()->sole()->basis);
    }

    public function test_nobody_rates_the_own_business_and_a_block_of_the_poster_does_not_stop_it(): void
    {
        $chat = $this->dealt();
        $business = Business::query()->forceCreate(['owner_id' => $this->asker->id, 'name' => 'করিম স্টোর', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $chat->ad->forceFill(['business_id' => $business->id])->save();
        $this->rate($chat)->assertSessionHasErrors(['rating' => 'নিজের বা নিজের ব্যবসার বিজ্ঞাপন নিয়ে মতামত দেওয়া যায় না।']);
        $chat->ad->forceFill(['business_id' => null])->save();

        DB::transaction(fn () => AdChatBlocks::stop((string) $this->asker->id, null, (string) $this->person->id));
        $this->rate($chat)->assertSessionHasErrors('rating');
        DB::table('ad_chat_blocks')->delete();
        $ban = $this->ban($this->asker);
        $this->rate($chat)->assertSessionHasErrors('rating');
        $ban->delete();
        AdSettings::fake(['ratings_on' => 0]);
        $this->rate($chat)->assertSessionHasErrors('rating');
        AdSettings::fake();

        AdChatBlocks::block((string) $this->asker->id, (string) $this->person->id);
        $this->rate($chat)->assertSessionHasNoErrors();
        $this->assertSame(1, AdRating::query()->count());

        // A stranger neither reads nor writes it.
        $this->as($this->newPerson());
        $this->get(route('account.ad_ratings.write', $chat))->assertNotFound();
        $this->rate($chat)->assertNotFound();
    }

    public function test_no_number_link_or_forbidden_word_from_either_side(): void
    {
        $chat = $this->dealt();
        ModerationRule::query()->create(['title_bn' => 'মাদক', 'title_en' => 'Drugs', 'match_type' => 'words', 'terms' => 'ইয়াবা', 'action' => 'block', 'reason_bn' => 'না', 'reason_en' => 'no']);
        foreach (['কল দিন ০১৭১২৩৪৫৬৭৮', 'দেখুন https://example.com', 'me@example.com', 'সে ইয়াবা বেচে'] as $bad) {
            $this->rate($chat, ['body' => $bad])->assertSessionHasErrors('body');
        }
        $this->assertSame(0, AdRating::query()->count());
        $this->rate($chat, ['body' => '<b>ভালো</b> মানুষ, ৫/৫'])->assertSessionHasNoErrors();
        $rating = AdRating::query()->sole();
        $this->as($this->person);
        $this->post(route('account.ad_ratings.answer', $rating), ['answer' => 'আমাকে 01812345679 এ কল দিন'])->assertSessionHasErrors('answer');
        $this->assertNull($rating->refresh()->answer);
        $html = $this->get(route('ads.person', $this->person))->assertOk()->getContent();
        $this->assertStringNotContainsString('<b>ভালো</b>', $html);
        $this->assertNoNumber($html);
    }

    public function test_the_buyer_named_at_sold_is_asked_once(): void
    {
        $ad = $this->liveAd();
        $chat = $this->talk($ad);
        $elsewhere = $this->talk($other = $this->liveAd(picture: 2));
        $this->as($this->person);
        $this->assertNoNumber($this->get(route('account.ads.show', $ad))->assertOk()->assertSee('কার কাছে বিক্রি হলো?')->assertSee('করিম শেখ ('));
        $this->post(route('account.ads.sold', $ad), ['sold_for' => '', 'buyer_chat' => $elsewhere->id])->assertNotFound();
        $this->assertSame(Ad::LIVE, $ad->refresh()->state);
        $this->post(route('account.ads.sold', $ad), ['sold_for' => '১৭,০০০', 'buyer_chat' => $chat->id])->assertSessionHasNoErrors();
        $this->assertSame([Ad::SOLD, 1700000, 1], [$ad->refresh()->state, $ad->sold_paisa, AdRatingAsk::query()->count()]);
        $told = DB::table('notifications')->where('user_id', $this->asker->id)->where('title', 'কেনাকাটা কেমন হলো?')->where('channel', 'in_app')->sole();
        $this->assertSame(route('account.ad_ratings.write', $chat, absolute: false), $told->url);
        $this->get(route('account.ads.show', $ad))->assertOk()->assertDontSee('কে কিনলেন?');

        // Without an answer of the poster it is the naming that counts.
        $this->as($this->asker);
        $this->rate($chat)->assertSessionHasNoErrors();
        $this->assertSame('sold', AdRating::query()->sole()->basis);

        // Named later, on the page of the sold ad; only out of the own list.
        $this->as($this->person);
        $this->post(route('account.ads.sold', $other), ['sold_for' => ''])->assertSessionHasNoErrors();
        $this->get(route('account.ads.show', $other))->assertOk()->assertSee('কে কিনলেন?');
        $this->post(route('account.ad_ratings.ask', $other), ['buyer_chat' => ''])->assertSessionHasErrors('buyer_chat');
        $this->post(route('account.ad_ratings.ask', $other), ['buyer_chat' => $chat->id])->assertNotFound();
        $this->post(route('account.ad_ratings.ask', $other), ['buyer_chat' => $elsewhere->id])->assertSessionHas('status', __('ad_rating.done.asked'));
        $this->post(route('account.ad_ratings.ask', $other), ['buyer_chat' => $elsewhere->id])->assertSessionHas('status', __('ad_rating.done.asked_before'));
        $this->assertSame(2, DB::table('notifications')->where('title', 'কেনাকাটা কেমন হলো?')->where('channel', 'in_app')->count());
        $this->as($this->asker);
        $this->post(route('account.ad_ratings.ask', $other), ['buyer_chat' => $elsewhere->id])->assertNotFound();
    }

    public function test_the_average_from_three_on_and_one_question_for_a_list(): void
    {
        config(['hisabdali.storefront.sample_products' => false]);
        $ad = $this->liveAd();
        $list = route('ads.category', ['fridges', 'district' => 'all']);
        $queries = function () use ($list): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($list)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->as($this->asker);
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee('এখনো কেউ মতামত দেননি।');
        $queries();
        $before = $queries();
        $this->another($ad, 5);
        $this->another($ad, 4);
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee('২ টা মতামত')->assertDontSee('৪.৫');
        $this->get($list)->assertDontSee('গড় তারা');
        $this->get(route('ads.person', $this->person))->assertOk()->assertSee('গড় দেখানো হবে ৩ টা মতামত হলে।')->assertSee('কথা রেখেছেন, জিনিসও ভালো।')->assertSee('জিনিস লেখার মতো নয়');
        $this->another($ad, 5);
        $this->assertSame($before, $queries());
        $this->get($list)->assertSee('গড় তারা')->assertSee('৪.৬ (৩)');
        $this->assertNoNumber($this->get(route('ads.person', $this->person))->assertOk()->assertSee('৪.৬'));
        $this->another($ad, 1);
        $this->signedOut();
        $this->assertNoNumber($this->get(route('ads.person.ratings', $this->person))->assertOk()->assertSee('৩.৭')->assertSee('ঢাকা')->assertSee('মতামত কেউ মুছতে পারে না।'));
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertSee(route('ads.person.ratings', $this->person), false);

        // The page stays without an ad on show, not for somebody who is hidden, and not while it is off.
        $ad->forceFill(['state' => Ad::CLOSED, 'closed_at' => now()])->save();
        $this->get(route('ads.person.ratings', $this->person))->assertOk()->assertSee('রহিম');
        $ban = $this->ban($this->person);
        $this->get(route('ads.person.ratings', $this->person))->assertNotFound();
        $ban->delete();
        AdSettings::fake(['ratings_on' => 0]);
        $this->get(route('ads.person.ratings', $this->person))->assertNotFound();
        AdSettings::fake();
        $this->get(route('ads.person.ratings', $this->asker))->assertNotFound();
        $this->assertSame(4, AdRatings::ofPerson((string) $this->person->id)->total());
    }
}
