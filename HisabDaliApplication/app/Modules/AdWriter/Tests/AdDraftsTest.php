<?php

namespace App\Modules\AdWriter\Tests;

use App\Modules\AdWriter\Models\AdAiDraft;
use App\Modules\AdWriter\Support\AdDrafts;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\AiCredits\Models\AiCreditEntry;
use App\Modules\AiCredits\Models\AiCreditGrant;
use App\Modules\AiCredits\Support\AiCreditWallet;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Tests\AdTestSetup;
use App\Modules\Classifieds\Tests\LiveAds;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Privacy\Support\Consents;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M80.17 An ad written from its pictures: who pays, what stands on the form, what the person has to read, and what never comes through. Added by hand (batch 48). */
class AdDraftsTest extends TestCase
{
    use AdTestSetup {
        tearDown as tearDownAds;
    }
    use AdWriterSetup;
    use LiveAds;

    protected function tearDown(): void
    {
        $this->aiTearDown();
        $this->tearDownAds();
    }

    public function test_nothing_is_offered_while_it_is_off_or_nobody_pays(): void
    {
        // Everything starts off.
        $this->assertFalse(AiSettings::DEFAULTS['features']['ad_writer'] || AiSettings::DEFAULTS['features']['ad_reply']);
        $this->assertSame([0, 0, 0, 0], array_map(fn (string $k) => (int) AdSettings::defaults()[$k], ['ai_free_on', 'ai_person_month', 'ai_all_day', 'ai_shown']));
        $ad = $this->begin();
        $this->get(route('ads.create'))->assertOk()->assertDontSee(route('ads.photo_start'));
        $this->post(route('ads.photo_start'), ['photos' => [$this->picture()]])->assertNotFound();
        $this->press($ad)->assertSessionHasErrors('ai');

        // On, but no business and HisabDali does not pay.
        $this->aiOn();
        $this->get(route('ads.edit', $ad))->assertOk()->assertDontSee('value="ai_write"', false);
        $this->press($ad)->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.nobody_pays')]);

        // The made-up AI is never there on the real site.
        $this->hisabdaliPays();
        $this->get(route('ads.edit', $ad))->assertSee('value="ai_write"', false);
        $this->app['env'] = 'production';
        $this->get(route('ads.edit', $ad))->assertDontSee('value="ai_write"', false);
        $this->app['env'] = 'testing';

        // Without a picture, without consent, under 18.
        $this->press($ad)->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.photos')]);
        $this->write($ad, ['photos' => [$this->picture()]]);
        Consents::setOptional($this->person, 'ai_processing', false, 'web');
        $this->get(route('ads.edit', $ad))->assertSee(__('ad_writer.no_ai.consent'))->assertDontSee('value="ai_write"', false);
        $this->press($ad->refresh())->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.consent')]);
        $this->consentAi($this->person);
        $this->person->forceFill(['is_minor' => true])->save();
        $this->press($ad)->assertSessionHasErrors('ai');
        $this->assertSame([], FakeProvider::$calls);
        $this->assertSame(0, AdAiDraft::query()->count());
    }

    public function test_the_pictures_become_a_form_that_the_person_reads_and_sends(): void
    {
        $this->aiOn();
        $this->hisabdaliPays();
        $ad = $this->bare();
        $this->assertSame('', $ad->title);
        $this->assertWords($this->get(route('ads.edit', $ad)));
        $this->answer();
        $this->press($ad, ['ai_words' => 'ফোন ০১৭১২৩৪৫৬৭৮, ২ বছর ব্যবহার'])->assertSessionHasNoErrors()->assertRedirect(route('ads.edit', $ad).'#top');

        // One picture went, small and as JPEG; the number did not.
        $this->assertCount(1, FakeProvider::$calls);
        $picture = FakeProvider::$calls[0]['opts']['pictures'][0];
        $this->assertSame([1024, 'image/jpeg'], [getimagesizefromstring($picture['bytes'])[0], $picture['mime']]);
        $this->assertStringNotContainsString('1712345678', $this->sentWords());
        $this->assertStringNotContainsString('রহিম', $this->sentWords());
        $this->assertStringContainsString('fridges = ', $this->sentWords());

        // Only on the form: the ad itself did not change.
        $this->assertSame(['', null, null], [$ad->refresh()->title, $ad->description, $ad->ad_category_id]);
        $draft = $this->lastDraft($ad);
        $this->assertSame([AdAiDraft::PROPOSED, null], [$draft->state, $draft->business_id]);
        $this->assertEqualsCanonicalizing(['title', 'description', 'category', 'condition', 'brand', 'details.litres'], $draft->filled);
        $this->assertArrayNotHasKey('details.warranty', $draft->proposed);
        $this->assertSame('252', $draft->proposed['details.litres']);
        $page = $this->get(route('ads.edit', $ad));
        $this->assertWords($page);
        $page->assertSee('Walton ফ্রিজ, রুপালি রং')->assertSee('name="ai_seen[]" value="details.litres"', false)->assertSee(__('ad_writer.check'))->assertSee(__('ad_writer.unsure'));
        $this->assertWords($this->withSession(['locale' => 'en'])->get(route('ads.edit', $ad)));
        $this->withSession(['locale' => 'bn']);

        // Kept as it is: the fields nobody read stand in the way of sending.
        $form = ['title' => $draft->proposed['title'], 'description' => $draft->proposed['description'], 'details' => ['litres' => '২৫২'], 'contact' => 'chat', 'mobile' => ''];
        $this->write($ad, $form)->assertSessionHasNoErrors();
        $ad->refresh();
        $this->assertSame([true, 'fridges', 'good'], [$ad->ai_words, $ad->category->key, $ad->condition]);
        $this->get(route('ads.look', $ad))->assertRedirect(route('ads.edit', $ad))->assertSessionHasErrors(['title', 'description', 'category', 'brand', 'details.litres']);
        $this->sendIt($ad)->assertSessionHasErrors();
        $this->assertTrue($ad->refresh()->isDraft());

        // A new try that fails, or one that was not saved, takes no mark away.
        FakeProvider::failNext();
        $this->write($ad, ['do' => 'ai_write', 'ai_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('ai');
        $this->sendIt($ad)->assertSessionHasErrors();
        $this->answer(['title' => 'Walton ফ্রিজ, সাদা রং', 'description' => null]);
        $this->write($ad, ['do' => 'ai_write', 'ai_key' => (string) Str::uuid()] + $form)->assertSessionHasNoErrors();
        $this->sendIt($ad)->assertSessionHasErrors();
        $draft = $this->lastDraft($ad);
        $this->assertSame(['Walton ফ্রিজ, সাদা রং', $ad->description], [$draft->proposed['title'], $draft->proposed['description']]);
        $this->assertContains('description', $draft->filled);

        // One changed, one ticked, then the rest with one tick.
        $this->write($ad, ['title' => 'Walton ফ্রিজ ২৫২ লিটার, রুপালি', 'ai_seen' => ['category']] + $form)->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['description', 'condition', 'brand', 'details.litres'], $this->lastDraft($ad)->open);
        $this->write($ad, ['ai_seen' => ['all'], 'title' => 'Walton ফ্রিজ ২৫২ লিটার, রুপালি'] + $form)->assertSessionHasNoErrors();
        $draft->refresh();
        $this->assertSame([AdAiDraft::KEPT, [], false, true], [$draft->state, $draft->open, $draft->kept['title'], $draft->kept['description']]);
        $this->sendIt($ad)->assertSessionHasNoErrors();
        $this->assertSame(Ad::REVIEW, $ad->refresh()->state);

        // The admin and the poster read that the AI helped; buyers only when the admin wants so.
        $this->get(route('account.ads.show', $ad))->assertSee(__('ad_writer.words_of_ai.own'));
        $ad->forceFill(['state' => Ad::LIVE, 'live_at' => now(), 'listed_at' => now(), 'expires_at' => now()->addDays(9)])->save();
        $this->get(route('ads.show', $ad->slug))->assertOk()->assertDontSee(__('ad_writer.words_of_ai.buyer'));
        $this->hisabdaliPays(more: ['ai_shown' => 1]);
        $this->get(route('ads.show', $ad->slug))->assertSee(__('ad_writer.words_of_ai.buyer'));
        $this->signInAdmin(['super']);
        $this->get(route('admin.ads.show', $ad))->assertOk()->assertSee(__('ad_writer.words_of_ai.admin'));
    }

    public function test_what_the_person_wrote_stays_and_the_other_text_is_only_offered(): void
    {
        $this->aiOn();
        $this->hisabdaliPays();
        $ad = $this->finished();
        $was = $ad->only(['title', 'description', 'condition', 'ad_brand_id', 'details']);
        $this->answer(['category' => 'mobile_phones', 'condition' => 'fair']);
        $this->press($ad, $this->form(['do' => 'ai_write', 'ai_key' => (string) Str::uuid()]))->assertSessionHasNoErrors();
        $draft = $this->lastDraft($ad);
        $this->assertSame([[], $was], [$draft->filled, $ad->refresh()->only(array_keys($was))]);
        $this->get(route('ads.edit', $ad))->assertSee('Walton ফ্রিজ, রুপালি রং')->assertSee('value="ai_title"', false);
        $this->write($ad, ['do' => 'ai_title'])->assertSessionHasNoErrors();
        $this->assertSame(['Walton ফ্রিজ, রুপালি রং', $was['description'], 'fridges'], [$ad->refresh()->title, $ad->description, $ad->category->key]);
        $this->assertSame(['title'], $this->lastDraft($ad)->open);
        $this->assertTrue($ad->ai_words);
        $this->get(route('ads.look', $ad))->assertSessionHasErrors('title');
        // Written anew by the person: no word of the AI is left, and no mark.
        $this->write($ad, ['title' => 'পুরোনো ঠান্ডার যন্ত্র বিক্রি হবে'])->assertSessionHasNoErrors();
        $this->assertFalse($ad->refresh()->ai_words);
        $this->get(route('ads.look', $ad))->assertOk();

        // Thrown away: nothing stands on the form any more.
        $new = $this->bare();
        $this->answer();
        $this->press($new)->assertSessionHasNoErrors();
        $this->post(route('ads.save', $new), ['do' => 'ai_drop', 'title' => '', 'contact' => 'chat'])->assertSessionHasNoErrors();
        $this->get(route('ads.edit', $new))->assertDontSee('Walton ফ্রিজ, রুপালি রং');
    }

    public function test_pressed_twice_it_is_asked_and_paid_once_and_a_failure_costs_nothing(): void
    {
        $this->aiOn();
        $shop = $this->shopOf($this->person);
        $ad = $this->bare();
        $key = (string) Str::uuid();
        $this->get(route('ads.edit', $ad))->assertSee('রহিম স্টোর');
        FakeProvider::failNext();
        $this->press($ad)->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.failed')]);
        $this->assertSame([0, 1], array_map(intval(...), array_values((array) DB::table('ai_usage_monthly')->where('business_id', $shop->getKey())->first(['requests', 'requests_failed']))));
        $this->answer();
        $this->press($ad, ['ai_key' => $key])->assertSessionHasNoErrors();
        $this->press($ad, ['ai_key' => $key])->assertSessionHasNoErrors();
        $this->assertCount(2, FakeProvider::$calls);
        $this->assertSame(1, (int) DB::table('ai_usage_monthly')->where('business_id', $shop->getKey())->value('requests'));
        $this->assertSame((string) $shop->getKey(), $this->lastDraft($ad)->business_id);
        $this->assertSame(0, DB::table('ai_person_usage')->count());

        // The free ones are used: credit, and the page says so before.
        AiSettings::fake(['default_monthly_requests' => 1, 'features' => ['ad_writer' => true] + AiSettings::DEFAULTS['features']]);
        $this->get(route('ads.edit', $ad))->assertSee(__('ad_writer.payer.short', ['name' => 'রহিম স্টোর', 'cost' => '২', 'have' => '০']));
        $this->press($ad)->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.business_limit')]);
        AiCreditWallet::add($shop, 5, AiCreditEntry::GRANT, new AiCreditGrant, null);
        $this->answer();
        $this->press($ad)->assertSessionHasNoErrors();
        $this->assertSame(3, AiCreditWallet::balance($shop));
    }

    public function test_only_a_business_where_one_may_use_ai_pays_and_the_person_picks_which(): void
    {
        $this->aiOn();
        $this->hisabdaliPays();
        $one = $this->shopOf($this->person, 'রহিম স্টোর');
        $two = $this->shopOf($this->person, 'রহিম খামার');
        $stranger = $this->shopOf($this->newPerson(['mobile' => '+8801799999999']), 'অন্যের দোকান');
        $ad = $this->bare();
        // Two of them: it must be said which. HisabDali does not pay for somebody with a business.
        $this->press($ad)->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.payer')]);
        $this->press($ad, ['ai_payer' => (string) $stranger->getKey()])->assertSessionHasErrors('ai');
        $this->press($ad, ['ai_payer' => 'hisabdali'])->assertSessionHasErrors('ai');
        $this->answer();
        $this->press($ad, ['ai_payer' => (string) $two->getKey()])->assertSessionHasNoErrors();
        $this->assertSame([(string) $two->getKey()], AiCall::query()->pluck('business_id')->all());
        $this->enableAi($two, false);
        $this->enableAi($one, false);
        // AI is on in none of them: then HisabDali.
        $this->answer();
        $this->press($ad)->assertSessionHasNoErrors();
        $this->assertSame(1, AiCall::query()->whereNull('business_id')->count());
    }

    public function test_hisabdali_pays_up_to_its_two_numbers(): void
    {
        $this->aiOn();
        $this->hisabdaliPays(month: 2, day: 3);
        $ad = $this->bare();
        $this->get(route('ads.edit', $ad))->assertSee(__('ad_writer.payer.platform', ['left' => '২']));
        FakeProvider::failNext();
        $this->press($ad)->assertSessionHasErrors('ai');
        foreach ([1, 2] as $n) {
            $this->answer();
            $this->press($ad)->assertSessionHasNoErrors();
        }
        $this->press($ad)->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.person_month')]);

        // Another person has a share too, until the day is full for everybody.
        $other = $this->newPerson(['name' => 'করিম শেখ', 'mobile' => '+8801755667788']);
        $this->consentAi($other);
        $this->actingAs($other, 'web');
        $theirs = $this->bare();
        $this->answer();
        $this->press($theirs)->assertSessionHasNoErrors();
        $this->press($theirs)->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.platform_day')]);
        $this->assertCount(4, FakeProvider::$calls);
        $rows = DB::table('ai_person_usage')->orderByDesc('requests')->get(['requests', 'requests_failed', 'requests_blocked'])->map(fn ($r) => array_values((array) $r))->all();
        $this->assertSame([[2, 1, 1], [1, 0, 1]], $rows);

        // The admin sees them as one line without a business, and in the list of calls.
        $this->signInAdmin(['super']);
        $page = $this->get(route('admin.ai_usage.index'));
        $this->assertWords($page);
        $page->assertSee(__('ai_usage.people'));
        $this->assertWords($this->get(route('admin.ai_usage.index', ['group_by' => 'feature']))->assertSee('ad_writer'));
        $this->assertWords($this->get(route('admin.ai_calls.index'))->assertSee(__('ai_usage.people')));
        $this->assertWords($this->get(route('admin.ai_calls.show', AiCall::query()->where('error', 'platform_day')->sole())));
        $this->assertWords($this->withSession(['locale' => 'en'])->get(route('admin.ai_usage.index')));

        // The next month begins anew.
        $this->travelTo(now('Asia/Dhaka')->startOfMonth()->addMonth()->addDay());
        auth('admin')->logout();
        $this->actingAs($this->person, 'web');
        $this->answer();
        $this->press($ad)->assertSessionHasNoErrors();
    }

    public function test_what_a_picture_cannot_tell_never_reaches_the_form(): void
    {
        $this->aiOn();
        $this->hisabdaliPays(50, 50);
        $ad = $this->bare();
        $this->answer(['title' => 'ফ্রিজ, কল দিন 01812345679', 'category' => 'weapons', 'condition' => 'excellent', 'description' => "রুপালি রঙের দুই দরজার ফ্রিজ, ভেতরে তিনটা তাক।\nমাত্র ৫ হাজার টাকা। কোনো সমস্যা নেই। ২ বছর ব্যবহার হয়েছে। ওয়ারেন্টি আছে। যোগাযোগ 01812345679। দেখুন www.example.com"]);
        $this->press($ad)->assertSessionHasNoErrors();
        $draft = $this->lastDraft($ad);
        $this->assertSame(['description' => 'রুপালি রঙের দুই দরজার ফ্রিজ, ভেতরে তিনটা তাক।'], $draft->proposed);
        // What the person said may be said again; the rest still not.
        $this->answer(['title' => null, 'category' => null, 'description' => 'রুপালি রঙের দুই দরজার ফ্রিজ। ২ বছর ব্যবহার হয়েছে। ওয়ারেন্টি আছে।']);
        $this->press($ad, ['ai_words' => '২ বছর ব্যবহার করেছি'])->assertSessionHasNoErrors();
        $this->assertSame('রুপালি রঙের দুই দরজার ফ্রিজ। ২ বছর ব্যবহার হয়েছে।', $this->lastDraft($ad)->proposed['description']);

        // Forbidden stays forbidden: said by the person it is not even asked, said by the AI nothing is filled.
        AdSettings::fake(['ai_free_on' => 1, 'ai_person_month' => 50, 'ai_all_day' => 50, 'banned_words' => 'পিস্তল']);
        $asked = count(FakeProvider::$calls);
        $this->press($ad, ['ai_words' => 'একটা পিস্তল'])->assertSessionHasErrors('ai');
        $this->assertCount($asked, FakeProvider::$calls);
        $this->answer(['title' => 'কালো রঙের পিস্তল একটা']);
        $this->press($ad)->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.forbidden')]);
        foreach (['unclear', 'forbidden'] as $result) {
            $this->answer(['result' => $result]);
            $this->press($ad)->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.'.$result)]);
        }
        FakeProvider::respond(['text' => 'no json at all']);
        $this->press($ad)->assertSessionHasErrors(['ai' => __('ad_writer.no_ai.failed')]);
        // Bad input by hand.
        $this->press($ad, ['ai_key' => 'x', 'ai_words' => str_repeat('ক', 301)])->assertSessionHasErrors(['ai_key', 'ai_words']);
        $this->press($ad, ['ai_seen' => 'title', 'ai_words' => ['x']])->assertSessionHasErrors(['ai_seen', 'ai_words']);
    }

    public function test_another_persons_draft_is_not_there(): void
    {
        $this->aiOn();
        $this->hisabdaliPays();
        $ad = $this->bare();
        $other = $this->newPerson(['mobile' => '+8801755667788']);
        $this->consentAi($other);
        $this->actingAs($other, 'web');
        $this->press($ad)->assertNotFound();
        $this->post(route('account.ads.auto', $ad), ['on' => 1])->assertNotFound();
        $this->assertSame([], FakeProvider::$calls);
    }

    public function test_the_price_is_the_middle_of_what_others_ask_and_never_the_ais(): void
    {
        $this->aiOn();
        $ad = $this->finished();
        $this->get(route('ads.edit', $ad))->assertSee(__('ad_writer.price.none'))->assertDontSee('value="ai_price"', false);
        $this->write($ad, ['do' => 'ai_price'])->assertSessionHasErrors(['price' => __('ad_writer.price.none')]);
        $this->assertSame(1800000, $ad->refresh()->price_paisa);
        // Five others: 10, 12, 14, 16, 18 thousand; the middle one is 14.
        foreach ([1000000, 1200000, 1400000, 1600000, 1800000] as $i => $paisa) {
            $this->liveAd('ফ্রিজ '.$i, 'fridges', ['ad_brand_id' => $ad->ad_brand_id, 'condition' => 'good', 'price_type' => 'total', 'price_paisa' => $paisa, 'photos' => 0]);
        }
        $this->get(route('ads.edit', $ad))->assertSee('value="ai_price"', false)->assertSee(__('ad_writer.price.take', ['price' => '৳১৪,০০০']));
        $this->write($ad, ['do' => 'ai_price', 'price' => ''])->assertSessionHasNoErrors();
        $this->assertSame(1400000, $ad->refresh()->price_paisa);
        $this->assertSame([], FakeProvider::$calls);
    }

    public function test_the_admin_types_the_numbers_before_hisabdali_pays(): void
    {
        AdSettings::fake(null);
        $this->signInAdmin(['super']);
        $save = fn (array $form) => $this->put(route('admin.ads.settings.save'), ['group' => 'ai'] + $form);
        $save(['ai_free_on' => '1', 'ai_person_month' => '0', 'ai_all_day' => '০'])->assertSessionHasErrors(['ai_person_month', 'ai_all_day']);
        $save(['ai_free_on' => '1', 'ai_person_month' => '৩', 'ai_all_day' => '০'])->assertSessionHasErrors(['ai_all_day']);
        $this->assertSame(0, (int) AdSettings::get('ai_free_on'));
        $save(['ai_free_on' => '1', 'ai_person_month' => '৩', 'ai_all_day' => '১০০'])->assertSessionHasNoErrors();
        $this->assertSame([1, 3, 100], array_map(fn ($k) => (int) AdSettings::get($k), ['ai_free_on', 'ai_person_month', 'ai_all_day']));
    }

    public function test_both_languages_have_the_same_words(): void
    {
        $keys = fn (string $l) => array_keys(Arr::dot(require app_path('Modules/AdWriter/lang/'.$l.'/ad_writer.php')));
        $this->assertSame($keys('bn'), $keys('en'));
    }

    public function test_it_goes_after_ninety_days_and_with_the_ad(): void
    {
        $this->aiOn();
        $this->hisabdaliPays();
        $ad = $this->bare();
        $this->answer();
        $this->press($ad)->assertSessionHasNoErrors();
        $set = collect(ExportSets::personal($this->person))->firstWhere('key', 'ad_ai_drafts');
        $this->assertSame(1, $set['query']->count());
        $this->assertSame(0, AdDrafts::run());
        $this->travel(91)->days();
        $this->assertSame(1, AdDrafts::run());
        $this->travelBack();
        $this->answer();
        $this->press($ad)->assertSessionHasNoErrors();
        Ads::forget((string) $this->person->getKey());
        $this->assertSame(0, AdAiDraft::query()->count());
    }
}
