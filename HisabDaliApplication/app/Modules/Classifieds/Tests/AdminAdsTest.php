<?php

namespace App\Modules\Classifieds\Tests;

use App\Models\Setting;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\DataExports\Support\ExportSets;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.02 The admin's look at sent ads, taking one down, the rules and limits; and what goes with the account of a person. Added by hand (batch 19). */
class AdminAdsTest extends TestCase
{
    use AdTestSetup;

    public function test_the_admin_sees_what_was_sent_and_never_a_draft(): void
    {
        $sent = $this->sentAd(1);
        $draft = $this->finished(2, ['title' => 'গোপন খসড়া ফ্রিজের কথা']);
        $photo = $draft->photos()->sole();
        $this->signInAdmin();

        $this->get(route('admin.ads.index'))->assertOk()->assertSee($sent->number)->assertSee(__('classifieds.admin.no_approval_yet'))->assertDontSee($draft->title);
        $this->get(route('admin.ads.index', ['status' => 'all']))->assertOk()->assertSee($sent->number)->assertDontSee($draft->title);
        $this->get(route('admin.ads.index', ['q' => 'গোপন', 'status' => 'all']))->assertOk()->assertDontSee($draft->title);
        $this->get(route('admin.ads.index', ['category' => $this->kind('vehicles')->getKey()]))->assertOk()->assertDontSee($sent->number);
        $this->get(route('admin.ads.index', ['category' => $this->kind('home')->getKey()]))->assertOk()->assertSee($sent->number);
        $this->get(route('admin.ads.show', $draft))->assertNotFound();
        $this->get(route('admin.ads.photo', [$draft, $photo, 'big']))->assertNotFound();
        $this->get(route('admin.ads.photo', [$sent, $photo, 'big']))->assertNotFound();
        $this->post(route('admin.ads.take_down', $draft), ['reason' => 'খসড়া নামানো যায় না'])->assertNotFound();

        // The number is masked, the picture opens.
        $this->get(route('admin.ads.show', $sent))->assertOk()->assertSee('৫৬৭৮')->assertDontSee('01712345678')->assertDontSee('০১৭১২৩৪৫৬৭৮');
        $this->get(route('admin.ads.photo', [$sent, $sent->photos()->sole(), 'big']))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // Taken back to be changed: a draft again, and gone from here.
        $this->actingAs($this->person, 'web')->post(route('account.ads.change', $sent));
        $this->signInAdmin();
        $this->get(route('admin.ads.show', $sent))->assertNotFound();
    }

    public function test_taking_down_needs_a_reason_and_the_poster_reads_it(): void
    {
        $ad = $this->sentAd();
        $this->signInAdmin(['operations']);
        $this->post(route('admin.ads.take_down', $ad), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.ads.take_down', $ad), ['reason' => 'ছবিটা আপনার নিজের তোলা নয়'])->assertSessionHasNoErrors()->assertRedirect(route('admin.ads.show', $ad));
        $this->assertSame([Ad::REJECTED, 'ছবিটা আপনার নিজের তোলা নয়'], [$ad->refresh()->state, $ad->admin_reason]);
        $this->assertSame([1, 1], [$this->heard((string) $this->person->id, 'ad.for_poster'), DB::table('audit_logs')->where('event', 'platform.ad.taken_down')->count()]);
        $this->post(route('admin.ads.take_down', $ad), ['reason' => 'আবার একই কথা'])->assertSessionHas('error');
        $this->get(route('admin.ads.index', ['status' => 'rejected']))->assertOk()->assertSee($ad->number);

        $this->actingAs($this->person, 'web');
        $this->get(route('account.ads'))->assertOk()->assertSee('ছবিটা আপনার নিজের তোলা নয়');
        // It is over: neither changed nor closed, and it keeps its place among the free ones.
        $this->post(route('account.ads.change', $ad))->assertSessionHasErrors('ad');
        $this->post(route('account.ads.close', $ad))->assertSessionHasErrors('ad');
        AdSettings::fake(['free_other' => 1]);
        $this->sendIt($this->finished(2))->assertSessionHasErrors('ad');
    }

    public function test_a_repeated_picture_and_a_word_are_shown_on_both_ads(): void
    {
        $first = $this->sentAd(7);
        $this->actingAs($this->newPerson(), 'web');
        $second = $this->sentAd(7);
        $second->forceFill(['check_word' => 'replica'])->save();
        $this->signInAdmin();
        $this->get(route('admin.ads.index', ['status' => 'marked']))->assertOk()->assertSee($first->number)->assertSee($second->number)->assertSee(__('classifieds.admin.repeated'))->assertSee('replica');
        $this->get(route('admin.ads.show', $first))->assertOk()->assertSee(__('classifieds.admin.photo_same'))->assertSee($second->number);
        $this->get(route('admin.ads.show', $second))->assertOk()->assertSee($first->number);
    }

    public function test_only_admins_with_the_right_reach_the_pages(): void
    {
        $ad = $this->sentAd();
        $this->get(route('admin.ads.index'))->assertRedirect(route('admin.login'));
        $this->signInAdmin(['finance']);
        $this->get(route('admin.ads.index'))->assertForbidden();
        $this->get(route('admin.ad_categories.index'))->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.ads.show', $ad))->assertOk()->assertDontSee(__('classifieds.admin.take_down_help'));
        $this->post(route('admin.ads.take_down', $ad), ['reason' => 'আমার অধিকার নেই'])->assertForbidden();
        $this->get(route('admin.ads.settings'))->assertOk();
        $this->put(route('admin.ads.settings.save'), [])->assertForbidden();
        $this->get(route('admin.ad_categories.create'))->assertForbidden();
        $this->signInAdmin(['content']);
        $this->get(route('admin.ad_categories.create'))->assertOk();
    }

    public function test_the_admin_changes_limits_words_and_rules(): void
    {
        $this->signInAdmin();
        AdSettings::fake(null);
        $values = collect(AdSettings::all())->only([...array_keys(AdSettings::RANGES), ...AdSettings::WORDS])->all();
        $page = $this->get(route('admin.ads.settings'))->assertOk();
        $page->assertSee(__('classifieds.settings.fields.free_vehicles'))->assertSee('তলোয়ার');

        $this->put(route('admin.ads.settings.save'), ['free_mobile' => '৪', 'max_photos' => '২১'] + $values)->assertSessionHasErrors('max_photos');
        $this->put(route('admin.ads.settings.save'), ['open' => '1', 'free_mobile' => '৪', 'max_photos' => '২০'] + $values)->assertSessionHasNoErrors();
        $this->assertSame([4, 20, 0, 1], [AdSettings::free('mobile') ?? 4, (int) AdSettings::get('max_photos'), (int) AdSettings::get('limits_on'), (int) AdSettings::get('rules_version')]);
        $this->assertSame(4, (int) Setting::query()->find(AdSettings::KEY)->value['free_mobile']);

        // New rules get a new number and day by themselves, and are what a poster reads.
        $this->travelTo('2027-02-03 10:00:00');
        $this->put(route('admin.ads.settings.save'), ['open' => '1', 'limits_on' => '1', 'rules_bn' => "সত্যি কথা লিখুন\nভালো ছবি দিন"] + $values)->assertSessionHasNoErrors();
        $this->assertSame([2, '2027-02-03'], [(int) AdSettings::get('rules_version'), AdSettings::get('rules_on')]);
        $this->get(route('ads.rules'))->assertOk()->assertSee('ভালো ছবি দিন')->assertSee('০৩-০২-২০২৭')->assertDontSee(__('classifieds.rules.start')[1]);
        $this->assertGreaterThanOrEqual(2, DB::table('audit_logs')->where('event', 'platform.ad.settings.updated')->count());
    }

    public function test_every_admin_page_in_english_has_its_words(): void
    {
        $ad = $this->sentAd();
        $this->signInAdmin();
        $this->withSession(['locale' => 'en']);

        foreach ([route('admin.ads.index', ['status' => 'all']), route('admin.ads.show', $ad), route('admin.ads.settings'), route('admin.ad_categories.index'), route('admin.ad_categories.show', $this->kind('fridges')), route('admin.ad_categories.edit', $this->kind('home')),
            route('admin.ad_fields.index'), route('admin.ad_fields.create'), route('admin.ad_condition_sets.index'), route('admin.ad_condition_sets.create'), route('admin.ad_brands.index'), route('admin.ad_brands.show', $this->brandOf('motorcycles', 'Honda')),
            route('admin.ad_models.index'), route('admin.ad_models.edit', $this->modelOf('motorcycles', 'Honda', 'Livo'))] as $url) {
            $page = $this->get($url)->assertOk();
            $this->assertDoesNotMatchRegularExpression('/\b(classifieds|ad_[a-z_]+|admin|ui)\.[a-z_]+(\.[a-z_]+)*\b/', strip_tags((string) preg_replace('/<script.*?<\/script>/s', '', $page->getContent())), $url);
        }
    }

    public function test_the_account_goes_with_its_ads_and_pictures_and_the_export_holds_them(): void
    {
        $ad = $this->sentAd(1);
        $this->finished(2);
        $this->actingAs($this->newPerson(), 'web');
        $other = $this->sentAd(1);

        $sets = collect(ExportSets::personal($this->person))->keyBy('key');
        $this->assertSame([2, 2], [$sets['ads']['query']->count(), $sets['ad_photos']['query']->count()]);
        $this->assertNotContains('user_id', $sets['ads']['columns']);
        $this->assertEmpty(array_intersect(['path', 'thumb_path', 'file_hash', 'look_hash'], $sets['ad_photos']['columns']));

        $this->assertSame(6, $this->files());
        $request = AccountDeletion::request($this->person, 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame([0, 1, 2, 0], [Ad::query()->where('user_id', $this->person->id)->count(), Ad::query()->count(), $this->files(), DB::table('ad_photo_matches')->count()]);
        $this->assertNotNull($other->fresh());
        $this->assertNull($ad->fresh());
    }
}
