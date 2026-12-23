<?php

namespace App\Modules\AdRatings\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AdRatings\Models\AdRating;
use App\Modules\AdRatings\Support\AdRatings;
use App\Modules\AdRatings\Support\AdRatingSums;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\DataExports\Support\ExportSets;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M80.15 The poster answers once and asks HisabDali to look; an admin keeps, hides with a reason and shows again; who may what; the data of a person who leaves. Added by hand (batch 24). */
class AdRatingDeskTest extends TestCase
{
    use AdRatingTestSetup;

    private function rated(array $over = []): AdRating
    {
        $chat = $this->dealt();
        $this->rate($chat, $over)->assertSessionHasNoErrors();

        return AdRating::query()->sole();
    }

    public function test_the_poster_answers_once_and_asks_once(): void
    {
        $rating = $this->rated(['stars' => 1]);
        $this->post(route('account.ad_ratings.answer', $rating), ['answer' => 'আমি লেখক'])->assertNotFound();
        $this->as($this->newPerson());
        $this->post(route('account.ad_ratings.report', $rating), ['reason' => 'abuse', 'note' => 'অন্য মানুষ'])->assertNotFound();

        $admin = $this->signInAdmin(['content']);
        $support = $this->signInAdmin(['support']);
        $this->as($this->person);
        $this->assertNoNumber($this->get(route('account.ad_ratings.index'))->assertOk()->assertSee('কথা রেখেছেন, জিনিসও ভালো।')->assertSee('করিম, ঢাকা')->assertDontSee('করিম শেখ'));
        $this->post(route('account.ad_ratings.answer', $rating), ['answer' => ''])->assertSessionHasErrors('answer');
        $this->post(route('account.ad_ratings.answer', $rating), ['answer' => 'ধন্যবাদ, ভালো থাকবেন'])->assertSessionHasNoErrors();
        $this->post(route('account.ad_ratings.answer', $rating), ['answer' => 'আরেকটা'])->assertSessionHasErrors(['answer' => 'এই মতামতের উত্তর আগেই দেওয়া হয়েছে।']);
        $this->post(route('account.ad_ratings.report', $rating), ['reason' => 'low_stars', 'note' => 'এক তারা দিয়েছে'])->assertSessionHasErrors('reason');
        $this->post(route('account.ad_ratings.report', $rating), ['reason' => 'abuse', 'note' => 'না'])->assertSessionHasErrors('note');
        $this->post(route('account.ad_ratings.report', $rating), ['reason' => 'abuse', 'note' => 'আমাকে অপমান করেছে'])->assertSessionHasNoErrors();
        $this->post(route('account.ad_ratings.report', $rating), ['reason' => 'private', 'note' => 'আবার বলছি'])->assertSessionHasErrors('reason');
        $this->assertSame(['ধন্যবাদ, ভালো থাকবেন', AdRating::ASKED, false], [$rating->refresh()->answer, $rating->report_state, $rating->isHidden()]);
        // Whoever may decide hears it, once.
        $this->assertSame([1, 0], [$this->heard((string) $admin->id, 'ad.for_support'), $this->heard((string) $support->id, 'ad.for_support')]);
        $this->get(route('ads.person', $this->person))->assertOk()->assertSee('ধন্যবাদ, ভালো থাকবেন')->assertSee('বিজ্ঞাপনদাতার উত্তর');
        $this->as($this->asker);
        $this->get(route('account.ad_ratings.index'))->assertOk()->assertSee('ধন্যবাদ, ভালো থাকবেন');
    }

    public function test_an_admin_keeps_hides_with_a_reason_and_shows_again(): void
    {
        $rating = $this->rated(['stars' => 1, 'body' => 'বাজে লোক একটা']);
        $this->rate($rating->chat, ['stars' => 2, 'body' => 'বাজে লোক, খুব বাজে']);
        $this->as($this->person);
        $this->post(route('account.ad_ratings.report', $rating), ['reason' => 'abuse', 'note' => 'আমাকে অপমান করেছে']);

        $this->signInAdmin(['support']);
        $this->get(route('admin.ad_ratings.index'))->assertOk()->assertSee('গালি বা অপমান');
        $this->assertNoNumber($this->get(route('admin.ad_ratings.show', $rating))->assertOk()->assertSee('আমাকে অপমান করেছে')->assertSee('বাজে লোক একটা')->assertDontSee('মতামত লুকান'));
        $this->post(route('admin.ad_ratings.hide', $rating), ['reason' => 'abuse', 'note' => 'এতে গালি আছে'])->assertForbidden();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.ad_ratings.index'))->assertForbidden();

        $this->signInAdmin(['content']);
        $this->get(route('admin.ad_ratings.index', ['q' => 'বাজে']))->assertOk()->assertSee('রহিম মিয়া');
        $this->post(route('admin.ad_ratings.keep', $rating), ['note' => 'এটা শুধু মত, গালি নয়'])->assertSessionHas('success');
        $this->post(route('admin.ad_ratings.keep', $rating), ['note' => 'আবার রাখছি'])->assertSessionHas('error');
        $this->post(route('admin.ad_ratings.hide', $rating), ['reason' => 'bad', 'note' => 'এতে গালি আছে'])->assertSessionHasErrors('reason');
        $this->post(route('admin.ad_ratings.hide', $rating), ['reason' => 'abuse', 'note' => 'এতে অপমান করা হয়েছে'])->assertSessionHas('success');
        $this->post(route('admin.ad_ratings.hide', $rating), ['reason' => 'abuse', 'note' => 'আরেকবার লুকাই'])->assertSessionHas('error');
        // Hidden for insults: its place and its stars stay.
        $sum = AdRatingSums::of((string) $this->person->id);
        $this->assertSame([1, 2, 1], [$sum->ratings, $sum->stars, $sum->hidden]);
        $this->signedOut();
        $this->get(route('ads.person.ratings', $this->person))->assertOk()->assertSee('এতে অপমান করা হয়েছে')->assertDontSee('খুব বাজে')->assertSee('এর তারা গড়ের হিসাবে আছে।');
        $this->as($this->asker);
        $this->get(route('account.ad_ratings.index'))->assertOk()->assertSee('খুব বাজে')->assertSee('এতে অপমান করা হয়েছে');
        $this->rate($rating->chat, ['stars' => 5])->assertSessionHasErrors('rating');
        $this->as($this->person);
        $this->get(route('account.ad_ratings.index'))->assertOk()->assertDontSee('খুব বাজে');
        $this->post(route('account.ad_ratings.answer', $rating), ['answer' => 'উত্তর দিই'])->assertSessionHasErrors('answer');

        $this->signInAdmin(['operations']);
        $this->post(route('admin.ad_ratings.show_again', $rating), ['note' => 'ভুলে লুকানো হয়েছিল'])->assertSessionHas('success');
        $this->post(route('admin.ad_ratings.show_again', $rating), ['note' => 'ভুলে লুকানো হয়েছিল'])->assertSessionHas('error');
        $this->assertSame([false, 0], [$rating->refresh()->isHidden(), AdRatingSums::of((string) $this->person->id)->hidden]);
        // About something else: the stars leave the average.
        $this->post(route('admin.ad_ratings.hide', $rating), ['reason' => 'other_matter', 'note' => 'এটা অন্য বিজ্ঞাপনের কথা'])->assertSessionHas('success');
        $this->assertSame([0, 0, 1], array_values(AdRatingSums::of((string) $this->person->id)->only(['ratings', 'stars', 'hidden'])));
        $this->assertSame(['market.ad_rating.hidden', 'market.ad_rating.kept', 'market.ad_rating.shown_again'], AuditLog::query()->whereIn('event', ['market.ad_rating.hidden', 'market.ad_rating.kept', 'market.ad_rating.shown_again'])->distinct()->orderBy('event')->pluck('event')->all());
        $this->assertStringNotContainsString('খুব বাজে', AuditLog::query()->where('event', 'like', 'market.ad_rating.%')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_an_admin_does_not_decide_about_themselves(): void
    {
        $rating = $this->rated();
        $admin = $this->signInAdmin(['content']);
        foreach (['user_id', 'poster_id'] as $side) {
            $was = $rating->refresh()->{$side};
            $rating->forceFill([$side => $admin->id])->save();
            $this->post(route('admin.ad_ratings.hide', $rating), ['reason' => 'abuse', 'note' => 'এতে গালি আছে'])->assertSessionHas('error', __('ad_rating.errors.own_matter'));
            $rating->forceFill([$side => $was])->save();
        }
        $this->assertFalse($rating->refresh()->isHidden());
    }

    public function test_an_opinion_outlives_the_ad_but_not_the_account_of_the_poster(): void
    {
        $rating = $this->rated();
        $sets = collect(ExportSets::personal($this->asker))->keyBy('key');
        $this->assertSame('কথা রেখেছেন, জিনিসও ভালো।', $sets['ad_ratings']['query']->get()->sole()->body);
        $about = collect(ExportSets::personal($this->person))->keyBy('key')['ad_ratings_about_me'];
        $this->assertSame(1, $about['query']->get()->count());
        $this->assertSame([], array_intersect($about['columns'], ['user_id', 'shown_name', 'district']));

        // Taking the ad back as a draft and deleting it does not take the opinion along.
        $ad = Ads::change($rating->ad);
        Ads::delete($ad);
        $this->assertSame([null, 1], [$rating->refresh()->ad_id, AdRatingSums::of((string) $this->person->id)->ratings]);

        AdRatings::forget((string) $this->asker->id);
        $this->assertSame([null, '', 'একজন ক্রেতা'], [$rating->refresh()->user_id, $rating->shown_name, $rating->personLabel()]);
        AdRatings::forget((string) $this->person->id);
        $this->assertSame([0, 0], [AdRating::query()->count(), AdRatingSums::of((string) $this->person->id)->ratings]);
        $this->assertStringContainsString('AdRatings::forget', (string) file_get_contents((new \ReflectionClass(AccountDeletion::class))->getFileName()));
        $this->assertSame(0, Ad::query()->whereKey($ad->getKey())->count());
        $this->assertTrue(User::query()->whereKey($this->person->id)->exists());
    }

    public function test_the_tables_can_be_taken_away_and_made_again_and_both_languages_have_the_same_words(): void
    {
        $this->rated();
        $migration = require app_path('Modules/AdRatings/Database/Migrations/2026_12_29_108100_create_ad_ratings_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('ad_ratings') || Schema::hasTable('ad_rating_sums'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('ad_rating_asks'));

        foreach (['AdRatings' => 'ad_rating', 'AdSearches' => 'ad_search', 'Classifieds' => 'classifieds'] as $module => $file) {
            $keys = fn (string $l) => array_keys(Arr::dot(require app_path('Modules/'.$module.'/lang/'.$l.'/'.$file.'.php')));
            $this->assertEqualsCanonicalizing($keys('bn'), $keys('en'), $file);
        }
    }

    public function test_every_page_in_english_without_a_missing_word(): void
    {
        AdSettings::fake(['rating_shown_from' => 1]);
        $rating = $this->rated();
        $second = $this->dealt($this->liveAd(picture: 2));
        $sold = $this->liveAd(picture: 3);
        $this->talk($sold);
        $this->as($this->person);
        $this->post(route('account.ad_ratings.report', $rating), ['reason' => 'private', 'note' => 'It names my street']);
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $words = '/\b(ad_rating|ad_search|ad_chat|shop_review|classifieds|ads_public|ad_boosts|market|site|account|admin|ui)\.[a-z_]+/';
        $check = function (array $urls) use ($words) {
            foreach ($urls as $url) {
                $html = strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent()));
                $this->assertDoesNotMatchRegularExpression($words, $html, $url);
            }
        };
        $check([route('account.ad_ratings.index'), route('account.ads.show', $sold), route('ads.person', $this->person), route('ads.person.ratings', $this->person), route('ads.show', $sold->slug), route('ads.category', 'fridges'), route('account.home')]);
        $this->get(route('account.ads.show', $sold))->assertSee('Sold to whom?');
        $this->as($this->asker);
        $check([route('account.ad_ratings.index', ['about' => 'given']), route('account.ad_ratings.write', $second), route('account.ad_ratings.write', $rating->chat), route('account.ad_chats.show', $second), route('account.ad_chats.show', $rating->chat)]);
        $this->signInAdmin(['super']);
        $check([route('admin.ad_ratings.index'), route('admin.ad_ratings.show', $rating), route('admin.ads.settings')]);
        AdRatings::hide($rating, 'private', 'A street was named', (string) $this->newPerson()->id);
        $check([route('admin.ad_ratings.index', ['status' => 'hidden']), route('admin.ad_ratings.show', $rating), route('ads.person.ratings', $this->person)]);
    }
}
