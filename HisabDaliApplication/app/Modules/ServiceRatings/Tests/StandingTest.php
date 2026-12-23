<?php

namespace App\Modules\ServiceRatings\Tests;

use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Models\StandingStep;
use App\Modules\ServiceRatings\Support\RatingDesk;
use App\Modules\ServiceRatings\Support\Standing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M81.12 The least rating, training and stops, what HisabDali decides about ratings and providers, and the rules on the settings page. Added by hand (batch 24). */
class StandingTest extends TestCase
{
    use RatingTestSetup, RefreshDatabase;

    public function test_too_few_stars_lead_to_a_training_and_bookings_go_on(): void
    {
        $admin = $this->admin();
        // Four are too few to judge; old ones do not count.
        $this->many([1, 1, 1], at: now()->subDays(200)->toDateTimeString());
        $this->many([3, 4, 4, 4]);
        $this->assertSame([0, ['avg' => 3.8, 'count' => 4]], [StandingStep::query()->count(), Standing::recent((string) $this->cool->id)]);
        $this->many([4]);
        $step = StandingStep::query()->sole();
        $this->assertSame(['training', 'rating', 3.8, 5, null], [$step->kind, $step->why, $step->rating_avg, $step->rating_count, $step->ended_at]);
        $this->assertSame([null, true], [Standing::stops($this->cool), $this->cool->isBookable()]);
        $owner = $this->cool->business->owner;
        $this->assertSame([1, 1], [$this->title((string) $owner->id, 'গড় তারা কমে গেছে'), $this->title((string) $admin->id, 'সেবাদাতার প্রশিক্ষণ দরকার')]);
        // Once is enough while it waits.
        $this->many([1]);
        $this->assertSame(1, StandingStep::query()->count());
        $this->asProvider();
        $this->get(route('panel.service_ratings.index'))->assertOk()->assertSee(__('service_rating.standing.training'))->assertSee(__('service_rating.standing.do.training'));

        // HisabDali marks it as done; from then on only new ratings count.
        $this->admin();
        $this->get(route('admin.service_ratings.index', ['status' => 'standing']))->assertOk()->assertSee('কুল কেয়ার');
        $this->get($page = route('admin.service_ratings.provider', $this->cool->id))->assertOk()->assertSee(__('service_rating.admin.end.training'));
        $this->travel(1)->hours();
        $this->post(route('admin.service_ratings.step_end', $step->id), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.service_ratings.step_end', $step->id), ['note' => 'ফোনে দেখানো হয়েছে'])->assertRedirect($page)->assertSessionHas('success');
        $this->post(route('admin.service_ratings.step_end', $step->id), ['note' => 'আবার চাপা হলো'])->assertSessionHas('error');
        $this->assertSame(1, $this->title((string) $owner->id, 'প্রশিক্ষণ শেষ'));
        $this->travel(1)->hours();
        $this->many([3, 3, 3, 3]);
        $this->assertSame(1, StandingStep::query()->count());
        $this->many([3]);
        $this->assertSame(2, StandingStep::query()->count());
    }

    public function test_exactly_the_least_is_enough_and_the_admin_can_choose_a_stop(): void
    {
        $this->many([4, 4, 4, 4, 4]);
        $this->assertSame(0, StandingStep::query()->count());
        $this->rules(['rating_low_do' => 'nothing']);
        $this->many([1, 1, 1]);
        $this->assertSame(0, StandingStep::query()->count());
        $this->rules(['rating_low_do' => 'stop', 'rating_least' => '0']);
        $this->many([1]);
        $this->assertSame(0, StandingStep::query()->count());
        $this->rules(['rating_low_do' => 'stop', 'rating_least' => '35']);
        $this->many([1]);
        $this->assertSame(['stop', __('service_rating.standing.stopped'), false], [StandingStep::query()->sole()->kind, Standing::stops($this->cool), $this->cool->isBookable()]);
        $this->admin();
        $this->post(route('admin.service_ratings.step_end', StandingStep::query()->sole()->id), ['note' => 'কথা হয়েছে, চালু থাক'])->assertSessionHas('success');
        $this->assertTrue($this->cool->refresh()->isBookable());
        $this->assertSame(1, $this->title((string) $this->cool->business->owner_id, 'আবার নতুন বুকিং আসবে'));
    }

    public function test_an_admin_pauses_or_trains_with_a_reason_and_never_the_own_business(): void
    {
        $admin = $this->admin();
        $to = route('admin.service_ratings.step', $this->cool->id);
        $this->post($to, ['kind' => 'pause', 'note' => 'অভিযোগ আছে'])->assertSessionHasErrors('days');
        $this->post($to, ['kind' => 'warning', 'note' => 'অভিযোগ আছে'])->assertSessionHasErrors('kind');
        $this->post($to, ['kind' => 'pause', 'days' => '৯১', 'note' => 'অভিযোগ আছে'])->assertSessionHasErrors('days');
        $this->post($to, ['kind' => 'pause', 'days' => '৫', 'note' => 'তিনটা অভিযোগ দেখা হচ্ছে'])->assertSessionHas('success');
        $this->assertStringContainsString('০১-০১-২০২৭', (string) Standing::stops($this->cool));
        $this->post($to, ['kind' => 'training', 'note' => 'মেশিন ধোয়া শেখানো দরকার'])->assertSessionHas('success');
        $this->post($to, ['kind' => 'training', 'note' => 'মেশিন ধোয়া শেখানো দরকার'])->assertSessionHas('error');
        $this->post($to, ['kind' => 'stop', 'note' => 'মালিক ফোন ধরেন না'])->assertSessionHas('success');
        $this->assertSame(__('service_rating.standing.stopped'), Standing::stops($this->cool));
        $this->asProvider();
        $this->get(route('panel.service_ratings.index'))->assertOk()->assertSee('তিনটা অভিযোগ দেখা হচ্ছে')->assertSee('মালিক ফোন ধরেন না');
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee(__('service_rating.standing.stopped'));
        $this->assertSame(3, DB::table('audit_logs')->where('event', 'commerce.service.standing.begun')->count());

        $this->signInAdmin(['support']);
        $this->get(route('admin.service_ratings.provider', $this->cool->id))->assertOk()->assertDontSee(__('service_rating.admin.put_help'));
        $this->post($to, ['kind' => 'stop', 'note' => 'মালিক ফোন ধরেন না'])->assertForbidden();
        $this->signInAdmin(['content']);
        $this->get(route('admin.service_ratings.index'))->assertForbidden();
        $this->cold->business->forceFill(['owner_id' => $admin->id])->save();
        $this->actingAs($admin, 'admin');
        $this->freshAccess();
        $this->post(route('admin.service_ratings.step', $this->cold->id), ['kind' => 'training', 'note' => 'নিজের দোকান এটা'])->assertSessionHas('error', __('service_rating.errors.own_business_admin'));
    }

    public function test_a_rating_is_kept_hidden_and_shown_again(): void
    {
        $row = $this->openRating(stars: 1);
        RatingDesk::report($row, 'abuse', 'গালি দিয়েছেন', $this->cool->business->owner);
        $admin = $this->admin();
        $this->assertSame(0, $this->title((string) $admin->id, 'একটা মতামত দেখতে বলা হয়েছে'));
        $page = route('admin.service_ratings.show', $row->id);
        $this->get(route('admin.service_ratings.index'))->assertOk()->assertSee($row->booking->number);
        $this->get($page)->assertOk()->assertSee('গালি দিয়েছেন')->assertSee(__('service_rating.admin.keep'))->assertSee(__('service_rating.words.provider.at_home'));
        $this->post(route('admin.service_ratings.keep', $row->id), ['note' => 'এটা গালি নয়'])->assertRedirect($page)->assertSessionHas('success');
        $this->post(route('admin.service_ratings.keep', $row->id), ['note' => 'এটা গালি নয়'])->assertSessionHas('error');
        $this->assertSame(['kept', null], [$row->refresh()->report_state, $row->hidden_at]);

        $hide = route('admin.service_ratings.hide', $row->id);
        $this->post($hide, ['note' => 'কারণ ছাড়া'])->assertSessionHasErrors('reason');
        $this->post($hide, ['reason' => 'abuse', 'note' => 'একটা শব্দ খারাপ ছিল'])->assertSessionHas('success');
        // The place says why; the stars stay in the average.
        $this->get($url = route('services.provider.ratings', $this->cool->slug))->assertOk()->assertDontSee('ভালো কাজ করেছেন')->assertSee('একটা শব্দ খারাপ ছিল')->assertSee(__('service_rating.still_counts'));
        $this->assertSame([1, 1.0], [$this->cool->refresh()->rating_count, $this->cool->rating_avg]);
        $this->asBuyer()->get(route('services.booking', $row->booking->number))->assertOk()->assertSee('একটা শব্দ খারাপ ছিল')->assertSee('ভালো কাজ করেছেন');
        $this->assertSame(1, $this->title((string) $this->buyer->id, 'আপনার মতামত লুকানো হয়েছে'));
        $this->admin();
        $this->post(route('admin.service_ratings.show_again', $row->id), ['note' => 'ঠিক আছে, থাকুক'])->assertSessionHas('success');
        $this->get($url)->assertOk()->assertSee('ভালো কাজ করেছেন');
        // About another job: the stars go too.
        $this->post($hide, ['reason' => 'wrong_job', 'note' => 'অন্য দোকানের কথা'])->assertSessionHas('success');
        $this->assertSame([0, null], [$this->cool->refresh()->rating_count, $this->cool->rating_avg]);
        $this->get(route('admin.service_ratings.index', ['status' => 'hidden', 'q' => 'কুল']))->assertOk()->assertSee($row->booking->number);
        $this->get(route('admin.service_ratings.index', ['q' => 'নেই এমন']))->assertOk()->assertSee(__('ui.no_match'));
        $this->assertSame(1, ServiceRating::query()->where('side', 'buyer')->count());
    }

    public function test_the_rules_are_on_the_settings_page(): void
    {
        ServiceSettings::fake(null);
        $this->assertSame([30, 7, 3, '40', 'training', 5, 180, 3, 'pause', 3, 7, 3, 60], array_map(ServiceSettings::get(...), ['rating_days', 'rating_edit_days', 'rating_shown_from', 'rating_least', 'rating_low_do', 'rating_least_from', 'rating_least_days', 'calloff_free', 'calloff_do', 'calloff_pause_1', 'calloff_pause_2', 'buyer_marks_max', 'buyer_marks_days']));
        $this->admin();
        $now = ServiceSettings::all();
        $form = array_intersect_key($now, ServiceSettings::RANGES + ServiceSettings::CHOICES) + ['slots' => implode("\n", $now['slots'])] + array_fill_keys(array_keys(array_filter(array_intersect_key($now, array_flip(ServiceSettings::SWITCHES)))), '1');
        $save = fn (array $over) => $this->put(route('admin.services.settings.save'), $over + $form);
        $save(['rating_least' => '41', 'calloff_free' => '৪০', 'rating_low_do' => 'fine'])->assertSessionHasErrors(['rating_least', 'calloff_free', 'rating_low_do']);
        $save(['rating_least' => '45', 'calloff_free' => '৫', 'calloff_pause_1' => '২', 'rating_low_do' => 'stop'])->assertSessionHasNoErrors();
        ServiceSettings::fake(null);
        $this->assertSame([4.5, 5, 2, 'stop'], [Standing::least(), ServiceSettings::get('calloff_free'), ServiceSettings::get('calloff_pause_1'), ServiceSettings::get('rating_low_do')]);
        $this->get(route('services.policy'))->assertOk()->assertSee('মাসে ৫ বারের বেশি')->assertDontSee('service_policy.');
    }
}
