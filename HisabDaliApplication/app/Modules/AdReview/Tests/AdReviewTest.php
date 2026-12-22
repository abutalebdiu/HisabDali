<?php

namespace App\Modules\AdReview\Tests;

use App\Models\User;
use App\Modules\AdReview\Controllers\AdReviewController;
use App\Modules\AdReview\Models\AdDecision;
use App\Modules\AdReview\Models\AdRejectReason;
use App\Modules\AdReview\Support\AdFlags;
use App\Modules\AdReview\Support\AdReviews;
use App\Modules\AdReview\Support\AdSanctions;
use App\Modules\AdReview\Support\SpokenNumber;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Models\AdSms;
use App\Modules\Classifieds\Support\Ads;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M80.07 The queue: approving, sending back, refusing, two admins at once, what the server finds, and ads that go live by themselves. Added by hand (batch 20). */
class AdReviewTest extends TestCase
{
    use AdReviewTestSetup;

    public function test_an_admin_makes_an_ad_live_and_the_next_one_comes_up(): void
    {
        $first = $this->sentAd(1);
        $this->travel(3)->hours();
        $second = $this->sentAd(2, ['title' => 'কাঠের খাট, সেগুন, দুই বছরের']);
        $this->signInAdmin(['verification']);

        // The one that waits longest comes first, and is late after two hours.
        $page = $this->get(route('admin.ads.index'))->assertOk()->assertSeeInOrder([$first->number, $second->number])->assertSee(__('ad_review.admin.late'))->assertSee('৩ ঘণ্টা');
        $page->assertSee(__('ad_review.admin.late_count', ['count' => '১', 'hours' => '২']));
        $this->get(route('admin.ads.show', $first))->assertOk()->assertSee(__('ad_review.form.approve'))->assertSee('ঝাপসা')->assertDontSee('01712345678')->assertDontSee('০১৭১২৩৪৫৬৭৮');

        $this->post(route('admin.ads.approve', $first), ['seen' => AdReviews::version($first)])->assertSessionHas('success')->assertRedirect(route('admin.ads.show', $second));
        $first->refresh();
        $this->assertSame([Ad::LIVE, true, true], [$first->state, $first->isShown(), $first->listed_at->equalTo($first->live_at)]);
        $this->assertSame(now()->addDays(60)->toDateString(), $first->expires_at->toDateString());
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'platform.ad.approved')->count());
        $this->assertStringContainsString($first->number, $this->lastNotice((string) $this->person->id));

        // The last one: back to the list.
        $this->post(route('admin.ads.approve', $second), ['seen' => AdReviews::version($second)])->assertRedirect(route('admin.ads.index'));
        $this->get(route('admin.ads.index'))->assertOk()->assertSee(__('ad_review.admin.empty.review'));
    }

    public function test_the_days_of_the_category_count_and_a_changed_ad_keeps_its_day_and_place(): void
    {
        $this->kind('fridges')->forceFill(['life_days' => 30])->save();
        $ad = $this->liveAd();
        $this->assertSame(now()->addDays(30)->toDateString(), $ad->expires_at->toDateString());
        [$listed, $ends] = [$ad->listed_at->toDateTimeString(), $ad->expires_at->toDateTimeString()];

        $this->travel(5)->days();
        $this->post(route('account.ads.change', $ad))->assertRedirect(route('ads.edit', $ad));
        $this->sendIt($ad)->assertSessionHasNoErrors();
        $admin = $this->signInAdmin();
        $ad = AdReviews::approve((string) $ad->id, (string) $admin->id);
        $this->assertSame([$listed, $ends], [$ad->listed_at->toDateTimeString(), $ad->expires_at->toDateTimeString()]);

        // Its days are over when it is approved again: new days, and on top.
        $this->as($this->person);
        $this->travel(26)->days();
        Ad::query()->whereKey($ad->id)->update(['state' => Ad::EXPIRED]);
        $this->post(route('account.ads.change', $ad))->assertSessionHasNoErrors();
        $this->sendIt($ad)->assertSessionHasNoErrors();
        $ad = AdReviews::approve((string) $ad->id, (string) $admin->id);
        $this->assertSame([now()->toDateString(), now()->addDays(30)->toDateString()], [$ad->listed_at->toDateString(), $ad->expires_at->toDateString()]);
    }

    public function test_an_ad_is_sent_back_with_a_reason_changed_and_approved(): void
    {
        $ad = $this->sentAd();
        $this->signInAdmin();
        $send = fn (array $form) => $this->post(route('admin.ads.send_back', $ad), $form + ['seen' => AdReviews::version($ad)]);
        $send([])->assertSessionHasErrors('fix_reason_key');
        // A forbidden thing cannot be put right.
        $send(['fix_reason_key' => 'forbidden'])->assertSessionHasErrors('fix_reason_key');
        $send(['fix_reason_key' => 'marked_photo', 'fix_words' => 'দুই নম্বর ছবিতে নম্বর আছে'])->assertSessionHasNoErrors();
        $this->assertSame([Ad::FIX, 'marked_photo'], [$ad->refresh()->state, $ad->reason_key]);

        // The poster reads why and what to do, on the list, on the ad and while changing it.
        $this->as($this->person);
        $todo = AdRejectReason::query()->where('key', 'marked_photo')->sole()->todo_bn;
        $this->assertStringContainsString('দুই নম্বর ছবিতে নম্বর আছে', $this->lastNotice((string) $this->person->id));
        $this->get(route('account.ads'))->assertOk()->assertSee('দুই নম্বর ছবিতে নম্বর আছে')->assertSee($todo)->assertSee(route('ads.rules'));
        $this->get(route('account.ads.show', $ad))->assertOk()->assertSee($todo);
        $this->post(route('account.ads.change', $ad));
        $this->get(route('ads.edit', $ad))->assertOk()->assertSee($todo);
        $this->sendIt($ad)->assertSessionHasNoErrors();
        $this->assertSame([Ad::REVIEW, null, null], [$ad->refresh()->state, $ad->reason_key, $ad->admin_reason]);

        // The admin still sees what was decided before.
        $this->signInAdmin();
        $this->get(route('admin.ads.show', $ad))->assertOk()->assertSee('দুই নম্বর ছবিতে নম্বর আছে')->assertSee(__('ad_review.admin.history'));
        $this->post(route('admin.ads.approve', $ad), ['seen' => AdReviews::version($ad)])->assertSessionHas('success');
        $this->assertTrue($ad->refresh()->isShown());
    }

    public function test_a_refused_ad_never_comes_back(): void
    {
        $ad = $this->sentAd();
        $this->signInAdmin();
        $this->post(route('admin.ads.refuse', $ad), $this->refusal($ad, 'not_a_reason'))->assertSessionHasErrors('reason_key');
        $this->post(route('admin.ads.refuse', $ad), $this->refusal($ad, 'forbidden'))->assertSessionHasNoErrors();
        $this->assertSame([Ad::REJECTED, 'forbidden'], [$ad->refresh()->state, $ad->reason_key]);
        $this->assertSame(0, AdSanction::query()->count());
        $this->as($this->person)->post(route('account.ads.change', $ad))->assertSessionHasErrors('ad');
        $this->get(route('account.ads'))->assertOk()->assertSee(route('site.contact'));
        $this->assertSame([AdDecision::REJECTED], AdDecision::query()->where('ad_id', $ad->id)->pluck('what')->all());
    }

    public function test_two_admins_at_once_and_an_ad_sent_anew_meanwhile(): void
    {
        $ad = $this->sentAd();
        $seen = AdReviews::version($ad);
        $one = $this->signInAdmin();
        $this->post(route('admin.ads.approve', $ad), ['seen' => $seen])->assertSessionHas('success');
        $this->signInAdmin();
        $this->post(route('admin.ads.refuse', $ad), $this->refusal($ad, 'forbidden'))->assertSessionHas('error', fn ($said) => str_contains($said, $one->name) && str_contains($said, $ad->number));
        $this->assertSame(Ad::LIVE, $ad->refresh()->state);

        // The poster changed it and sent it again while the page of the first sending was still open.
        $this->as($this->person);
        $this->travel(1)->minutes();
        $this->post(route('account.ads.change', $ad));
        $this->sendIt($ad)->assertSessionHasNoErrors();
        $this->signInAdmin();
        $this->post(route('admin.ads.approve', $ad), ['seen' => $seen])->assertSessionHas('error', __('ad_review.errors.changed'));
        $this->assertSame(Ad::REVIEW, $ad->refresh()->state);
    }

    public function test_nobody_decides_on_their_own_ad(): void
    {
        $admin = $this->signInAdmin();
        $admin->forceFill(['district' => 'dhaka', 'upazila' => 'সাভার'])->save();
        $this->as($admin);
        $ad = $this->sentAd();
        $other = $this->as($this->newPerson())->sentAd(2);
        $this->actingAs($admin, 'admin');
        $this->freshAccess();
        $this->get(route('admin.ads.show', $ad))->assertOk()->assertSee(__('ad_review.admin.own'))->assertDontSee(__('ad_review.form.approve_help'));
        $this->post(route('admin.ads.approve', $ad))->assertSessionHas('error', __('ad_review.errors.own'));
        $this->post(route('admin.ads.take_down', $ad), ['reason' => 'নিজেরটা নিজে'])->assertSessionHas('error', __('ad_review.errors.own'));
        $this->assertSame(Ad::REVIEW, $ad->refresh()->state);
        // After the other one, the own ad is not offered as the next.
        $this->post(route('admin.ads.approve', $other), ['seen' => AdReviews::version($other)])->assertRedirect(route('admin.ads.index'));
    }

    public function test_the_rights_of_the_roles(): void
    {
        $ad = $this->sentAd();
        $this->signInAdmin(['support']);
        $this->get(route('admin.ads.show', $ad))->assertOk()->assertSee(__('ad_review.admin.view_only'))->assertDontSee(__('ad_review.form.refuse_help'));
        foreach (['approve', 'send_back', 'refuse', 'looked', 'take_down'] as $act) {
            $this->post(route('admin.ads.'.$act, $ad))->assertForbidden();
        }
        $this->get(route('admin.ad_reports.index'))->assertForbidden();
        $this->get(route('admin.ad_people.index'))->assertOk()->assertDontSee(route('admin.ad_reports.index'));
        $this->post(route('admin.ad_people.give', $this->person))->assertForbidden();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.ads.index'))->assertForbidden();
        $this->get(route('admin.ad_people.index'))->assertForbidden();
        $this->get(route('admin.ad_reject_reasons.index'))->assertForbidden();
        $this->assertSame(Ad::REVIEW, $ad->refresh()->state);
    }

    public function test_the_server_marks_what_it_finds(): void
    {
        // The same person: the same title and picture again, and a number in the name.
        $first = $this->sentAd(1);
        // The form takes no digits in a name, but an account may have them.
        $second = $this->finished(1);
        $second->forceFill(['contact_name' => 'রহিম ০১৭১২৩৪৫'])->save();
        $this->sendIt($second)->assertSessionHasNoErrors();
        $second->refresh();
        $flags = collect($second->flags)->keyBy('key');
        $this->assertEqualsCanonicalizing(['same_title', 'same_photo', 'name'], $flags->keys()->all());
        $this->assertSame([$first->number, true, true], [$flags['same_title']['number'], $flags['same_title']['exact'], $flags['same_photo']['exact']]);
        $this->assertSame([], $first->flags);

        // Somebody else with the same picture.
        $third = $this->as($this->newPerson())->sentAd(1);
        $this->assertSame(['photo_other'], collect($third->flags)->pluck('key')->all());

        $this->signInAdmin();
        $this->get(route('admin.ads.index', ['status' => 'marked']))->assertOk()->assertSee($second->number)->assertSee($first->number)->assertSee(AdFlags::words($flags['name']));
        $this->get(route('admin.ads.show', $second))->assertOk()->assertSee(AdFlags::words($flags['same_title']));

        // Long ago is not again.
        $this->as($this->person)->travel(31)->days();
        $this->rules(['free_other' => 20]);
        $this->assertSame(['photo_other'], collect($this->sentAd(1)->flags)->pluck('key')->all());
    }

    public function test_a_price_far_from_the_middle_is_marked(): void
    {
        $this->rules(['limits_on' => 0, 'market_least' => 3, 'max_drafts' => 50]);
        foreach ([1, 2, 3] as $i) {
            $this->as($this->newPerson())->liveAd($i, ['price' => (string) (18000 + $i * 100)]);
        }
        $this->as($this->person);
        $low = $this->sentAd(11, ['price' => '২,০০০']);
        $this->assertSame([['price_low', 10]], collect($low->flags)->map(fn ($f) => [$f['key'], $f['percent']])->all());
        $this->assertStringContainsString('৳১৮,২০০', AdFlags::words($low->flags[0]));
        $high = $this->as($this->newPerson())->sentAd(12, ['price' => '90000']);
        $this->assertSame('price_high', $high->flags[0]['key']);
        $fair = $this->as($this->newPerson())->sentAd(13, ['price' => '১৭৫০০']);
        $this->assertSame([], $fair->flags);
        $this->signInAdmin();
        $this->get(route('admin.ads.show', $low))->assertOk()->assertSee('৳১৮,২০০');
    }

    public function test_numbers_hidden_in_words(): void
    {
        foreach (['কল দিন জিরো ওয়ান সেভেন ওয়ান টু থ্রি ফোর ফাইভ সিক্স সেভেন এইট নম্বরে', 'call zero one seven one two three four five six seven eight', '০১৭১২ তিন চার পাঁচ ৬৭৮ এ ফোন', 'আরও দেখুন amar dokan dot com', 'আমার দোকান ডট কম', 'gmail এ লিখুন'] as $text) {
            $this->assertTrue(SpokenNumber::in($text), $text);
        }
        foreach (['দুই বছর চালানো, তিন দরজার আলমারি, এক হাতে', 'Samsung A54 128GB ২০২৩, 8/256', 'সাইজ ৩৬ ৩৮ ৪০ ৪২ ৪৪ ৪৬', 'four doors, two locks', 'দাম ২৫০০০ টাকা, ৫ বছর'] as $text) {
            $this->assertFalse(SpokenNumber::in($text), $text);
        }
        $ad = $this->sentAd(1, ['description' => 'ভালো আছে, কল দিন জিরো ওয়ান সেভেন ওয়ান টু থ্রি ফোর ফাইভ সিক্স সেভেন এইট']);
        $this->assertSame(['contact'], collect($ad->flags)->pluck('key')->all());
    }

    public function test_titles_that_say_the_same(): void
    {
        $this->assertSame('exact', AdFlags::alike('Walton ফ্রিজ ২৫২ লিটার', 'walton ফ্রিজ 252 লিটার!'));
        $this->assertSame('nearly', AdFlags::alike('Walton ফ্রিজ ২৫২ লিটার ভালো আছে', 'ভালো আছে Walton ফ্রিজ ২৫২ লিটার বিক্রি'));
        $this->assertNull(AdFlags::alike('Walton ফ্রিজ ২৫২ লিটার', 'কাঠের খাট, সেগুন'));
        $this->assertNull(AdFlags::alike('Samsung A54 128GB', 'Samsung A55 256GB'));
    }

    public function test_an_ad_of_a_known_person_goes_live_by_itself_where_the_category_says_so(): void
    {
        $this->rules(['auto_on' => 1, 'auto_after' => 2, 'limits_on' => 0]);
        AdCategory::query()->whereKey($this->kind('home')->id)->update(['auto_live' => true]);
        $titles = ['Walton ফ্রিজ ২৫২ লিটার, ভালো আছে', 'Singer ছোট ফ্রিজ, ছাত্রদের জন্য', 'Vision ডিপ ফ্রিজ দোকানের', 'Minister ফ্রিজ নতুনের মতো', 'Marcel বড় ফ্রিজ পরিবারের', 'LG ফ্রিজ বিদেশ থেকে আনা'];
        $ads = [];
        foreach ([0, 1] as $i) {
            $ads[] = $this->liveAd($i + 1, ['title' => $titles[$i]]);
        }
        $this->assertTrue(AdReviews::isKnown($this->person->refresh()));

        $draft = $this->finished(3, ['title' => $titles[2]]);
        $this->get(route('ads.look', $draft))->assertOk()->assertSee(__('classifieds.look.at_once'));
        $this->sendIt($draft)->assertSessionHas('status', __('classifieds.done.sent_live', ['number' => $draft->refresh()->number]));
        $this->assertTrue($draft->isShown());
        $decision = AdDecision::query()->where('ad_id', $draft->id)->sole();
        $this->assertSame([true, null, 'live'], [$decision->by_machine, $decision->admin_id, $decision->what]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'market.ad.live_by_itself')->where('actor_type', 'system')->count());

        // An admin looks afterwards.
        $this->signInAdmin();
        $this->get(route('admin.ads.index', ['status' => 'machine']))->assertOk()->assertSee($draft->number)->assertDontSee($ads[0]->number);
        $this->get(route('admin.ads.show', $draft))->assertOk()->assertSee(__('ad_review.admin.to_look'));
        $this->post(route('admin.ads.looked', $draft))->assertSessionHas('success');
        $this->get(route('admin.ads.show', $draft))->assertOk()->assertDontSee(__('ad_review.admin.to_look'));
        $this->get(route('admin.ads.index', ['status' => 'machine']))->assertOk()->assertDontSee($draft->number);
        $this->assertNotNull($decision->refresh()->looked_at);

        // Anything found: an admin first. Another category, too.
        $this->as($this->person);
        $this->assertSame(Ad::REVIEW, $this->sentAd(4, ['title' => $titles[2]])->state);
        $this->rules(['auto_on' => 0, 'auto_after' => 2, 'limits_on' => 0]);
        $this->assertSame(Ad::REVIEW, $this->sentAd(5, ['title' => $titles[4]])->state);
        $this->rules(['auto_on' => 1, 'auto_after' => 2, 'limits_on' => 0]);
        AdCategory::query()->update(['auto_live' => false]);
        $this->assertSame(Ad::REVIEW, $this->sentAd(6, ['title' => $titles[5]])->state);
        AdCategory::query()->whereKey($this->kind('fridges')->id)->update(['auto_live' => true]);

        // One refused lately, a penalty, a number not proved: not known any more.
        AdReviews::takeDown((string) $ads[0]->id, 'forbidden', null, (string) User::factory()->create()->id);
        $this->assertFalse(AdReviews::isKnown($this->person));
        $this->travel(91)->days();
        $this->assertTrue(AdReviews::isKnown($this->person));
        $given = AdSanctions::give((string) $this->person->id, AdSanction::HIDDEN, now()->addDay(), 'পরীক্ষা', null, null);
        $this->assertFalse(AdReviews::isKnown($this->person));
        AdSanctions::lift((string) $given->id, 'ভুল ছিল', null);
        $this->assertTrue(AdReviews::isKnown($this->person));
        $this->person->forceFill(['mobile_verified_at' => null])->save();
        $this->assertFalse(AdReviews::isKnown($this->person));
    }

    public function test_a_live_one_is_taken_down_with_a_reason_of_the_list_or_own_words(): void
    {
        $ad = $this->liveAd();
        $this->signInAdmin(['operations']);
        $this->get(route('admin.ads.show', $ad))->assertOk()->assertSee(__('ad_review.form.down_help'))->assertDontSee(__('ad_review.form.approve_help'));
        $this->post(route('admin.ads.take_down', $ad), [])->assertSessionHasErrors('reason');
        $this->post(route('admin.ads.take_down', $ad), ['reason_key' => 'abroad'])->assertSessionHas('success');
        $this->assertSame([Ad::REJECTED, 'abroad', 'বাংলাদেশের বাইরের জিনিস'], [$ad->refresh()->state, $ad->reason_key, $ad->admin_reason]);
        $this->assertFalse($ad->isShown());
        $this->assertSame(AdDecision::DOWN, AdDecision::query()->where('ad_id', $ad->id)->latest('created_at')->orderByDesc('id')->first()->what);
    }

    public function test_sms_go_only_while_the_switch_is_on(): void
    {
        $this->liveAd(1);
        $this->assertSame(0, AdSms::query()->count());
        $this->rules(['sms_live' => 1, 'sms_fix' => 1]);
        $this->liveAd(2, ['title' => 'কাঠের খাট, সেগুন, দুই বছরের']);
        $ad = $this->sentAd(3, ['title' => 'স্টিলের আলমারি তিন পাল্লার']);
        AdReviews::refuse((string) $ad->id, 'fix', 'unclear_photo', null, (string) User::factory()->create()->id);
        $texts = AdSms::query()->orderBy('created_at')->orderBy('id')->pluck('body', 'event')->all();
        $this->assertEqualsCanonicalizing(['live', 'fix'], array_keys($texts));
        $this->assertStringContainsString('ঝাপসা', $texts['fix']);
        $this->assertLessThanOrEqual(2, AdSms::query()->max('segments'));
    }

    public function test_an_ad_of_somebody_shut_out_cannot_go_live(): void
    {
        $ad = $this->sentAd();
        $admin = $this->signInAdmin();
        AdSanctions::give((string) $this->person->id, AdSanction::BANNED, now()->addDays(5), 'নিয়ম মানেননি', null, (string) $admin->id);
        $this->post(route('admin.ads.approve', $ad), ['seen' => AdReviews::version($ad)])->assertSessionHas('error', __('ad_review.errors.poster_banned'));
        $this->assertSame('banned', Ads::whyNot($this->person));
        $this->assertSame(Ad::REVIEW, $ad->refresh()->state);
    }

    public function test_the_twelve_reasons_and_only_a_refusal_starts_the_ladder(): void
    {
        $this->assertSame(12, AdRejectReason::query()->count());
        $this->assertSame(['same_again'], AdRejectReason::query()->where('starts_ladder', true)->pluck('key')->all());
        $this->signInAdmin();
        $new = ['key' => 'too_dark', 'name_bn' => 'বেশি অন্ধকার', 'name_en' => 'Too dark', 'todo_bn' => 'আবার তুলুন।', 'todo_en' => 'Take it again.', 'outcome' => 'fix', 'starts_ladder' => '1', 'sort' => '২১০', 'is_active' => '1'];
        $this->post(route('admin.ad_reject_reasons.store'), $new)->assertSessionHasErrors('starts_ladder');
        $this->post(route('admin.ad_reject_reasons.store'), ['starts_ladder' => ''] + $new)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'platform.ad_reject_reasons.created')->count());

        // One that was used stays; switched off it cannot be picked.
        $ad = $this->sentAd();
        $this->signInAdmin();
        $this->post(route('admin.ads.send_back', $ad), ['fix_reason_key' => 'too_dark', 'seen' => AdReviews::version($ad)])->assertSessionHasNoErrors();
        $row = AdRejectReason::query()->where('key', 'too_dark')->sole();
        $this->delete(route('admin.ad_reject_reasons.destroy', $row))->assertSessionHas('error');
        $row->update(['is_active' => false]);
        $this->assertArrayNotHasKey('too_dark', AdRejectReason::options());
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $this->rules(['auto_on' => 1]);
        $ad = $this->liveAd(1);
        $again = $this->sentAd(1);
        $this->signInAdmin();
        $this->withSession(['locale' => 'en']);

        foreach ([...array_map(fn ($t) => route('admin.ads.index', ['status' => $t]), AdReviewController::TABS), route('admin.ads.show', $ad), route('admin.ads.show', $again), route('admin.ad_reject_reasons.index'), route('admin.ad_reject_reasons.create')] as $url) {
            $this->assertWordsThere($this->get($url)->assertOk(), $url);
        }
        $this->assertSame(array_keys(Arr::dot(__('ad_review', [], 'bn'))), array_keys(Arr::dot(__('ad_review', [], 'en'))));
    }
}
