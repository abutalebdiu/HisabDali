<?php

namespace App\Modules\AdReview\Tests;

use App\Http\Middleware\AdminAccess;
use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AdReview\Models\AdReport;
use App\Modules\AdReview\Support\AdReports;
use App\Modules\AdReview\Support\AdReviews;
use App\Modules\AdReview\Support\AdSanctions;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Sellers\Database\Seeders\ModerationRuleSeeder;
use App\Modules\Sellers\Models\ModerationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** M80.08 Reports, hiding by reports, the desk of the admin, the ladder of the same ad again, hiding and shutting out by hand, and the list of forbidden things. Added by hand (batch 20). */
class AdReportTest extends TestCase
{
    use AdReviewTestSetup;

    public function test_a_person_reports_an_ad_once_and_never_the_own(): void
    {
        $ad = $this->liveAd();
        $this->get(route('ads.report', $ad->slug))->assertOk()->assertSee(__('ad_review.report.mine'));
        $this->reportIt($ad)->assertSessionHasErrors(['reason' => __('ad_review.errors.own_report')]);

        $reader = $this->newPerson();
        $this->as($reader)->get(route('ads.report', $ad->slug))->assertOk()->assertSee($ad->title)->assertSee(__('ad_review.report.reasons.fraud'))->assertDontSee('01712345678')->assertDontSee('1712345678')->assertDontSee('০১৭১২৩৪৫৬৭৮');
        $this->post(route('ads.report.store', $ad->slug), [])->assertSessionHasErrors('reason');
        $this->reportIt($ad, 'nonsense')->assertSessionHasErrors('reason');
        $this->reportIt($ad, 'other')->assertSessionHasErrors('note');
        $this->reportIt($ad, 'other', 'ছবির জিনিস আর লেখা মেলে না')->assertSessionHasNoErrors()->assertRedirect(route('ads.reported', $ad->slug));
        $this->get(route('ads.reported', $ad->slug))->assertOk()->assertSee('৪ ঘণ্টা');
        // Pressed twice: one report, no error.
        $this->reportIt($ad)->assertRedirect(route('ads.reported', $ad->slug));
        $this->assertSame([1, null], [AdReport::query()->count(), $ad->refresh()->held_at]);
        $this->get(route('ads.report', $ad->slug))->assertOk()->assertSee(__('ad_review.report.told'));
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'market.ad.reported')->count());
    }

    public function test_a_login_and_a_proved_number_are_needed_and_only_shown_ads_are_found(): void
    {
        $ad = $this->liveAd();
        $waiting = $this->sentAd(2, ['title' => 'কাঠের খাট, সেগুন, দুই বছরের']);
        $this->signedOut();
        $this->get(route('ads.report', $ad->slug))->assertRedirect(route('login'));
        $this->reportIt($ad)->assertRedirect(route('login'));
        $this->as(User::factory()->unverified()->create())->reportIt($ad)->assertRedirect(route('mobile.prove'));
        $this->as($this->newPerson())->get(route('ads.report', $waiting->slug))->assertNotFound();
        $this->reportIt($waiting)->assertNotFound();
        $this->assertSame(0, AdReport::query()->count());
    }

    public function test_so_many_reports_a_day(): void
    {
        $this->rules(['reports_per_day' => 1]);
        $one = $this->liveAd(1);
        $two = $this->liveAd(2, ['title' => 'কাঠের খাট, সেগুন, দুই বছরের']);
        $this->as($this->newPerson())->reportIt($one)->assertSessionHasNoErrors();
        $this->reportIt($two)->assertSessionHasErrors('reason');
        $this->travel(1)->days();
        $this->reportIt($two)->assertSessionHasNoErrors();
        $this->assertSame(2, AdReport::query()->count());
    }

    public function test_three_people_hide_it_and_the_same_reports_never_twice(): void
    {
        $ad = $this->liveAd();
        $photo = $ad->photos()->sole();
        $admin = $this->signInAdmin(['verification']);
        $this->manyReport($ad, 2);
        $this->assertTrue($ad->refresh()->isShown());
        $last = $this->newPerson();
        $this->as($last)->reportIt($ad)->assertSessionHasNoErrors();
        $this->assertSame([false, 'reports', Ad::LIVE], [$ad->refresh()->isShown(), $ad->held_why, $ad->state]);
        $this->get(route('ads.photo', [$photo, 'big']))->assertNotFound();
        $this->reportIt($ad)->assertNotFound();
        $this->assertStringContainsString($ad->number, $this->lastNotice((string) $admin->id));

        // The poster reads that it is hidden, not who it was.
        $this->as($this->person)->get(route('account.ads'))->assertOk()->assertSee(__('ad_review.mine.held'))->assertDontSee($last->name);

        // The admin: on top of the desk, late after four hours.
        $this->travel(5)->hours();
        $this->actingAs($admin, 'admin')->withSession([AdminAccess::SIGNED_IN_AT => time(), AdminAccess::MFA_AT => time(), AdminAccess::LAST_SEEN => time()]);
        $this->freshAccess();
        $this->get(route('admin.ad_reports.index'))->assertOk()->assertSee($ad->number)->assertSee(__('ad_review.desk.hidden'))->assertSee(__('ad_review.admin.late'));
        $this->get(route('admin.ads.index', ['status' => 'held']))->assertOk()->assertSee($ad->number);
        $this->get(route('admin.ad_reports.show', $ad->number))->assertOk()->assertSee($last->name)->assertSee(__('ad_review.desk.record_none'))->assertDontSee(__('ad_review.desk.person_help'));
        $this->post(route('admin.ad_reports.fine', $ad->number))->assertSessionHas('success')->assertRedirect(route('admin.ad_reports.index'));
        $this->assertTrue($ad->refresh()->isShown());
        $this->assertStringContainsString($ad->number, $this->lastNotice((string) $last->id));
        $this->assertSame(['told' => 1, 'wrong' => 1], AdReports::records([(string) $last->id])[(string) $last->id]);
        // The second admin is told.
        $this->post(route('admin.ad_reports.fine', $ad->number))->assertSessionHas('error', fn ($said) => str_contains($said, $admin->name));

        // One of the same three changes nothing, two new ones neither; three new ones do.
        $this->as($last)->reportIt($ad)->assertRedirect(route('ads.reported', $ad->slug));
        $this->manyReport($ad, 2);
        $this->assertTrue($ad->refresh()->isShown());
        $this->manyReport($ad, 1);
        $this->assertFalse($ad->refresh()->isShown());
    }

    public function test_the_admin_takes_a_reported_ad_down_and_the_reporters_hear_only_that_it_was_looked_at(): void
    {
        $ad = $this->liveAd();
        $reader = $this->newPerson();
        $this->as($reader)->reportIt($ad, 'forbidden');
        $this->signInAdmin();
        $this->post(route('admin.ad_reports.down', $ad->number), [])->assertSessionHasErrors('reason');
        $this->post(route('admin.ad_reports.down', $ad->number), ['reason_key' => 'forbidden'])->assertSessionHas('success');
        $this->assertSame([Ad::REJECTED, 'down'], [$ad->refresh()->state, AdReport::query()->sole()->result]);
        $said = $this->lastNotice((string) $reader->id);
        $this->assertStringContainsString('রিপোর্ট দেখা হয়েছে', $said);
        $this->assertStringNotContainsString('নিষিদ্ধ', $said);
        // The poster heard twice: live, then taken down.
        $this->assertSame(2, $this->heard((string) $this->person->id, 'ad.for_poster'));
        $this->get(route('admin.ad_reports.index', ['status' => 'closed']))->assertOk()->assertSee($ad->number)->assertSee(__('ad_review.report.results.down'));
    }

    public function test_the_ad_goes_down_and_the_person_is_shut_out(): void
    {
        $ad = $this->liveAd();
        $this->as($this->newPerson())->reportIt($ad);
        $this->signInAdmin();
        $form = ['kind' => 'banned', 'days' => '৩০', 'why' => 'আগাম টাকা নিয়ে জিনিস দেননি'];
        $this->post(route('admin.ad_reports.person', $ad->number), $form)->assertSessionHasErrors('certain');
        $this->assertSame(Ad::LIVE, $ad->refresh()->state);
        $this->post(route('admin.ad_reports.person', $ad->number), $form + ['certain' => '1'])->assertSessionHas('success');
        $row = AdSanction::query()->sole();
        $this->assertSame([Ad::REJECTED, 'banned', null, now()->addDays(30)->toDateString()], [$ad->refresh()->state, $row->kind, $row->step, $row->until_at->toDateString()]);
        $this->assertSame('person', AdReport::query()->sole()->result);

        // Shut out: no new ad, the reason, until when and how to object.
        $this->as($this->person)->get(route('account.ads'))->assertOk()->assertSee(__('ad_review.mine.banned'))->assertSee('আগাম টাকা নিয়ে জিনিস দেননি')->assertSee(AdReviews::day($row->until_at, 'bn'))->assertSee(route('site.contact'));
        $this->get(route('ads.create'))->assertOk()->assertSee('আগাম টাকা নিয়ে জিনিস দেননি')->assertDontSee(__('classifieds.post.begin'));
        $this->post(route('ads.store'), ['title' => 'Honda Livo ২০২৩ মডেল'])->assertSessionHasErrors('title');
    }

    public function test_an_ad_taken_back_or_deleted_leaves_its_reports(): void
    {
        $ad = $this->liveAd();
        $this->manyReport($ad, 3);
        $this->as($this->person)->post(route('account.ads.change', $ad))->assertSessionHasNoErrors();
        $this->signInAdmin();
        $this->get(route('admin.ad_reports.show', $ad->number))->assertOk()->assertSee(__('ad_review.desk.draft'))->assertDontSee($ad->title);
        $this->post(route('admin.ad_reports.down', $ad->number), ['reason_key' => 'forbidden'])->assertSessionHasErrors('reason_key');
        $this->assertSame(3, AdReport::query()->open()->count());

        // Sent again: the reports are named, it does not go live by itself, and approving settles them.
        $this->as($this->person)->sendIt($ad)->assertSessionHasNoErrors();
        $this->assertSame([['key' => 'reports', 'count' => 3]], $ad->refresh()->flags);
        $this->signInAdmin();
        $this->post(route('admin.ads.approve', $ad), ['seen' => AdReviews::version($ad)])->assertSessionHas('success');
        $this->assertSame([true, 0], [$ad->refresh()->isShown(), AdReport::query()->open()->count()]);

        // Deleted after it was reported: the reports and the person are still there to decide on.
        $this->as($this->newPerson())->reportIt($ad);
        $this->as($this->person)->post(route('account.ads.change', $ad));
        $this->delete(route('account.ads.destroy', $ad))->assertSessionHasNoErrors();
        $this->signInAdmin();
        $this->get(route('admin.ad_reports.index'))->assertOk()->assertSee($ad->number);
        $this->get(route('admin.ad_reports.show', $ad->number))->assertOk()->assertSee(__('ad_review.desk.gone'))->assertSee($this->person->name);
        $this->post(route('admin.ad_reports.person', $ad->number), ['kind' => 'hidden', 'days' => '7', 'why' => 'রিপোর্টের পরে মুছে ফেলেছেন'])->assertSessionHas('success');
        $this->assertSame('hidden', AdSanction::query()->sole()->kind);
    }

    public function test_the_ladder_of_the_same_ad_again_goes_up_step_by_step(): void
    {
        $this->rules(['limits_on' => 0]);
        $good = $this->liveAd(1);
        $refuse = function (array $over) {
            $this->as($this->person);
            $ad = Ad::query()->where('user_id', $this->person->id)->where('state', Ad::REVIEW)->first() ?? $this->sentAd(1);

            return [$ad, fn () => $this->post(route('admin.ads.refuse', $ad), $this->refusal($ad, 'same_again', $over))];
        };

        // Step 1: all ads at the end of the list for 24 hours; the step has to be the one the admin saw.
        [$ad, $press] = $refuse([]);
        $this->signInAdmin(['verification']);
        $this->get(route('admin.ads.show', $ad))->assertOk()->assertSee(AdSanctions::stepWords(1));
        $press()->assertSessionHasErrors('reason_key');
        [, $press] = $refuse(['step' => '১']);
        $press()->assertSessionHasNoErrors();
        $this->assertSame([Ad::REJECTED, 'low', 1], [$ad->refresh()->state, AdSanction::query()->sole()->kind, AdSanction::query()->sole()->step]);
        $this->assertSame(now()->addHours(24)->format('Y-m-d H:i'), $good->refresh()->low_until->format('Y-m-d H:i'));
        $this->assertTrue($good->isShown());

        // Step 2: seven days; an ad approved meanwhile stands last too.
        $this->travel(2)->hours();
        [, $press] = $refuse(['step' => '2']);
        $press()->assertSessionHasNoErrors();
        $this->assertSame(now()->addDays(7)->format('Y-m-d H:i'), $good->refresh()->low_until->format('Y-m-d H:i'));
        $this->assertSame($good->low_until->toDateTimeString(), $this->as($this->person)->liveAd(9, ['title' => 'কাঠের খাট, সেগুন, দুই বছরের'])->low_until->toDateTimeString());

        // Step 3 hides: this admin may not, a super admin may.
        [, $press] = $refuse(['step' => '3']);
        $press()->assertSessionHasErrors('reason_key');
        $this->assertTrue($good->refresh()->isShown());
        $this->signInAdmin();
        $press()->assertSessionHasNoErrors();
        $this->assertFalse($good->refresh()->isShown());
        $this->as($this->person)->get(route('account.ads'))->assertSee(__('ad_review.mine.hidden'));

        // Step 4 shuts out for a year, with a second tick.
        $this->travel(8)->days();
        $this->assertTrue($good->refresh()->isShown());
        [$fourth] = $refuse([]);
        $this->signInAdmin();
        $this->get(route('admin.ads.show', $fourth))->assertOk()->assertSee(__('ad_review.ladder.sure'));
        $this->post(route('admin.ads.refuse', $fourth), $this->refusal($fourth, 'same_again', ['step' => '4']))->assertSessionHasErrors('sure');
        $this->post(route('admin.ads.refuse', $fourth), $this->refusal($fourth, 'same_again', ['step' => '4', 'sure' => '1']))->assertSessionHasNoErrors();
        $this->assertSame('banned', Ads::whyNot($this->person));
        $this->assertSame(now()->addDays(365)->toDateString(), AdSanction::query()->where('step', 4)->sole()->until_at->toDateString());

        // Steps are forgotten after so many months; one that was lifted does not count.
        $this->assertSame(4, AdSanctions::nextStep((string) $this->person->id));
        $this->travel(13)->months();
        $this->assertSame(1, AdSanctions::nextStep((string) $this->person->id));
    }

    public function test_another_reason_never_starts_the_ladder_and_a_live_one_can(): void
    {
        $ad = $this->liveAd();
        $other = $this->liveAd(2, ['title' => 'কাঠের খাট, সেগুন, দুই বছরের']);
        $this->signInAdmin();
        $this->post(route('admin.ads.take_down', $other), ['reason_key' => 'offensive', 'step' => '1'])->assertSessionHas('success');
        $this->assertSame(0, AdSanction::query()->count());
        $this->post(route('admin.ads.take_down', $ad), ['reason_key' => 'same_again', 'step' => '1'])->assertSessionHas('success');
        $row = AdSanction::query()->sole();
        AdSanctions::lift((string) $row->id, 'ভুল হয়েছিল', null);
        $this->assertSame(1, AdSanctions::nextStep((string) $this->person->id));
        $this->assertNull($ad->refresh()->low_until);
    }

    public function test_an_admin_hides_a_person_by_hand_and_lifts_it(): void
    {
        $ad = $this->liveAd();
        $admin = $this->signInAdmin(['operations']);
        $give = fn (array $form) => $this->post(route('admin.ad_people.give', $this->person), $form);
        $give(['kind' => 'low', 'why' => 'হাতে দেওয়া যায় না'])->assertSessionHasErrors('kind');
        $give(['kind' => 'hidden', 'days' => '৪০০০', 'why' => 'অনেক দিন'])->assertSessionHasErrors('days');
        $give(['kind' => 'hidden', 'days' => '', 'why' => 'তদন্ত চলছে'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertFalse($ad->refresh()->isShown());
        $give(['kind' => 'hidden', 'days' => '3', 'why' => 'আবার একই'])->assertSessionHasErrors('kind');
        $this->get(route('admin.ad_people.index'))->assertOk()->assertSee($this->person->name)->assertSee('তদন্ত চলছে');
        // Hidden, not shut out: a new ad can be sent.
        $this->assertNull(Ads::whyNot($this->person));

        $row = AdSanction::query()->sole();
        $this->post(route('admin.ad_people.lift', $row), [])->assertSessionHasErrors('lift_reason');
        $this->post(route('admin.ad_people.lift', $row), ['lift_reason' => 'সব ঠিক পাওয়া গেছে'])->assertSessionHas('success');
        $this->post(route('admin.ad_people.lift', $row), ['lift_reason' => 'আবার তুলছি'])->assertSessionHas('error', __('ad_review.errors.not_running'));
        $this->assertTrue($ad->refresh()->isShown());
        $this->assertSame([(string) $admin->id, 'সব ঠিক পাওয়া গেছে'], [(string) $row->refresh()->lifted_by, $row->lift_reason]);
        $this->assertSame(2, DB::table('audit_logs')->whereIn('event', ['platform.ad.person_hidden', 'platform.ad.person_lifted'])->count());
        // Nobody does this to themselves.
        $this->post(route('admin.ad_people.give', $admin), ['kind' => 'hidden', 'why' => 'নিজেকে নিজে'])->assertSessionHasErrors('kind');
    }

    public function test_finding_a_person_by_name_whole_number_or_ad(): void
    {
        $ad = $this->liveAd();
        $quiet = $this->newPerson(['name' => 'রহিম উদ্দিন চুপচাপ']);
        $this->signInAdmin(['support']);
        foreach (['রহিম মিয়া', '০১৭১২৩৪৫৬৭৮', '01712-345678', $ad->number, mb_strtolower($ad->number)] as $search) {
            $this->get(route('admin.ad_people.index', ['q' => $search]))->assertOk()->assertSee(route('admin.ad_people.show', $this->person))->assertDontSee($quiet->name)->assertDontSee('+8801712345678');
        }
        $this->get(route('admin.ad_people.index', ['q' => '0171234']))->assertOk()->assertSee(__('ad_review.person.found_none'));
        $this->get(route('admin.ad_people.show', $this->person))->assertOk()->assertSee($ad->number)->assertSee('৫৬৭৮')->assertDontSee('০১৭১২৩৪৫৬৭৮')->assertDontSee(__('ad_review.person.certain'));
    }

    public function test_the_rules_page_lists_what_cannot_be_advertised(): void
    {
        $this->seed(ModerationRuleSeeder::class);
        $this->signedOut();
        $page = $this->get(route('ads.rules'))->assertOk()->assertSee(__('ad_review.forbidden.title'))->assertSee('তলোয়ার')->assertSee('৩৬৫ দিন');
        $first = ModerationRule::query()->active()->where('action', 'block')->where('match_type', 'words')->firstOrFail();
        $page->assertSee($first->title_bn);
    }

    public function test_the_account_goes_and_the_export_holds_only_the_own(): void
    {
        $ad = $this->liveAd();
        $reader = $this->newPerson();
        $this->as($reader)->reportIt($ad, 'other', 'এটা আমার চুরি যাওয়া ফ্রিজ');
        AdSanctions::give((string) $this->person->id, AdSanction::HIDDEN, null, 'তদন্ত', null, null);
        $mine = collect(ExportSets::personal($reader))->keyBy('key');
        $this->assertSame([1, 0], [$mine['ad_reports']['query']->count(), $mine['ad_sanctions']['query']->count()]);
        $theirs = collect(ExportSets::personal($this->person))->keyBy('key');
        $this->assertSame([0, 1], [$theirs['ad_reports']['query']->count(), $theirs['ad_sanctions']['query']->count()]);
        $this->assertNotContains('poster_id', $mine['ad_reports']['columns']);

        // The one who reported goes: the report stays without the person and the words.
        $request = AccountDeletion::request($reader, 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $row = AdReport::query()->sole();
        $this->assertSame([null, null, 'open'], [$row->user_id, $row->note, $row->state]);
        $this->signInAdmin();
        $this->get(route('admin.ad_reports.show', $ad->number))->assertOk()->assertSee(__('ad_review.admin.nobody'));

        $request = AccountDeletion::request($this->person, 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame([0, 0, 0], [Ad::query()->count(), AdReport::query()->count(), AdSanction::query()->count()]);
    }

    public function test_the_migrations_go_down_and_up_again_with_rows_in_place(): void
    {
        $ad = $this->liveAd();
        $this->manyReport($ad, 1);
        $files = array_map(fn ($name) => require base_path('app/Modules/AdReview/Database/Migrations/2026_12_25_'.$name.'.php'), ['101100_create_ad_reject_reasons_table', '101200_create_ad_review_tables']);
        array_map(fn ($m) => $m->down(), array_reverse($files));
        $this->assertFalse(Schema::hasTable('ad_reports'));
        array_map(fn ($m) => $m->up(), $files);
        $this->assertSame([0, Ad::LIVE], [AdReport::query()->count(), $ad->refresh()->state]);
        $this->manyReport($ad, 1);
    }

    public function test_the_partial_of_the_public_page(): void
    {
        $ad = $this->liveAd();
        $draw = fn () => (string) view('ad_review::partials.report', ['ad' => $ad])->render();
        $this->assertStringNotContainsString(route('ads.report', $ad->slug), $draw());
        $this->signedOut();
        $this->assertStringContainsString(route('ads.report', $ad->slug), $draw());
        $this->as($this->newPerson())->reportIt($ad);
        $this->assertStringContainsString(__('ad_review.report.told'), $draw());
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $ad = $this->liveAd();
        $this->manyReport($ad, 3);
        $this->as($this->newPerson())->withSession(['locale' => 'en']);
        $second = AdReviews::approve((string) $this->sentAd(5, ['title' => 'কাঠের খাট, সেগুন, দুই বছরের'])->id, (string) User::factory()->create()->id);
        AdSanctions::give((string) $this->person->id, AdSanction::LOW, now()->addDay(), 'same', (string) $ad->id, null, 1);
        AdSanctions::give((string) $this->person->id, AdSanction::BANNED, null, 'fraud', null, null);
        $this->as($this->newPerson())->withSession(['locale' => 'en']);
        $pages = [route('ads.report', $second->slug), route('ads.reported', $second->slug), route('ads.rules')];
        foreach ($pages as $url) {
            $this->assertWordsThere($this->get($url)->assertOk(), $url);
        }
        $this->as($this->person)->withSession(['locale' => 'en']);
        foreach ([route('account.ads'), route('account.ads.show', $ad), route('ads.create')] as $url) {
            $this->assertWordsThere($this->get($url)->assertOk(), $url);
        }
        $this->signInAdmin();
        $this->withSession(['locale' => 'en']);
        foreach ([route('admin.ad_reports.index'), route('admin.ad_reports.show', $ad->number), route('admin.ad_people.index', ['q' => 'রহিম']), route('admin.ad_people.show', $this->person)] as $url) {
            $this->assertWordsThere($this->get($url)->assertOk(), $url);
        }
        $this->post(route('admin.ad_reports.fine', $ad->number));
        foreach ([route('admin.ad_reports.index', ['status' => 'closed']), route('admin.ad_reports.show', $ad->number), route('admin.ad_people.index', ['status' => 'over'])] as $url) {
            $this->assertWordsThere($this->get($url)->assertOk(), $url);
        }
    }
}
