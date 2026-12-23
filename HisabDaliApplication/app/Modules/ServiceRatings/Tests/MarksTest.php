<?php

namespace App\Modules\ServiceRatings\Tests;

use App\Models\User;
use App\Modules\ServiceBoard\Support\BoardActs;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceRatings\Models\ServiceMark;
use App\Modules\ServiceRatings\Models\StandingStep;
use App\Modules\ServiceRatings\Support\Marks;
use App\Modules\ServiceRatings\Support\RatingJob;
use App\Modules\ServiceRatings\Support\Standing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M81.12 Not coming, calling off, not at home, cancelling late: what counts, what follows step by step, objecting, and what a pause stops. Added by hand (batch 24). */
class MarksTest extends TestCase
{
    use RatingTestSetup, RefreshDatabase;

    private function id(): string
    {
        return (string) $this->cool->id;
    }

    /** @return list<string> */
    private function kinds(): array
    {
        return StandingStep::query()->where('service_provider_id', $this->id())->orderBy('begun_at')->orderBy('id')->pluck('kind')->all();
    }

    public function test_three_a_month_are_free_then_a_word_two_pauses_and_a_stop(): void
    {
        foreach (['09-11', '11-13', '14-16'] as $i => $slot) {
            $this->travel(1)->minutes();
            $this->fallen(day: '2026-12-3'.($i % 2));
        }
        $this->assertSame([3, [], null], [Marks::used($this->id()), $this->kinds(), Standing::stops($this->cool)]);

        // Before the button: how many, and what one more leads to.
        $b = $this->booking(['day' => '2026-12-31'], User::factory()->create());
        $owner = $this->cool->business->owner;
        Bookings::confirm((string) $this->cool->business_id, $b->number, $owner);
        $this->asProvider();
        $page = route('panel.service_bookings.show', $b->number);
        $this->get($page)->assertOk()->assertSee(__('service_rating.next.now', ['used' => '৩', 'free' => '৩']))->assertSee(__('service_rating.next.warning'));
        $this->travel(1)->minutes();
        $this->post(route('panel.service_bookings.call_off', $b->number), ['reason' => 'transport'])->assertSessionHasNoErrors();
        $this->assertSame([['warning'], null, 1], [$this->kinds(), Standing::stops($this->cool), $this->title((string) $owner->id, 'এই মাসে বেশি বাতিল হয়েছে')]);
        $this->get(route('panel.service_ratings.index'))->assertOk()->assertSee(__('service_rating.next.pause', ['days' => '৩']))->assertSee(__('service_rating.marks.kinds.called_off'));

        // What was asked for before the pause goes on.
        $asked = $this->booking(['day' => '2026-12-29'], User::factory()->create());
        $going = $this->booking(['day' => '2026-12-29', 'slot' => '14-16'], User::factory()->create());
        Bookings::confirm((string) $this->cool->business_id, $going->number, $owner);
        $this->travel(1)->minutes();
        $this->fallen();
        $this->assertSame(['warning', 'pause'], $this->kinds());
        $this->assertSame('30-12-2026', now()->addDays(3)->format('d-m-Y'));
        $this->assertStringContainsString('৩০-১২-২০২৬', (string) Standing::stops($this->cool));
        $this->assertFalse($this->cool->isBookable());
        $this->assertSame(['ঠান্ডা ঘর'], Offers::cards($this->item, 'dhaka', 'সাভার')->map(fn ($c) => $c->provider->name)->all());
        try {
            $this->booking(['day' => '2026-12-31'], User::factory()->create());
            $this->fail('booked in a pause');
        } catch (BookingException $e) {
            $this->assertSame('provider_gone', $e->reason);
        }
        $this->get(route('services.provider', $this->cool->slug))->assertOk()->assertSee(__('service_providers.public.resting'))->assertDontSee('সতর্কবার্তা');
        Bookings::confirm((string) $this->cool->business_id, $asked->number, $owner);
        $this->assertSame([ServiceBooking::CONFIRMED, ServiceBooking::CONFIRMED], [$asked->refresh()->state, $going->refresh()->state]);
        $this->asProvider();
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee('পর্যন্ত নতুন বুকিং বন্ধ')->assertSee(__('service_rating.standing.goes_on'));

        // One of those is called off in the pause: the longer one, then a stop until HisabDali looked.
        $this->travel(1)->minutes();
        Bookings::callOff((string) $this->cool->business_id, $asked->number, $owner, 'ill');
        $this->assertStringContainsString('০৩-০১-২০২৭', (string) Standing::stops($this->cool));
        $this->travel(1)->minutes();
        $admin = $this->admin();
        Bookings::callOff((string) $this->cool->business_id, $going->number, $owner, 'ill');
        $this->assertSame([['warning', 'pause', 'pause', 'stop'], __('service_rating.standing.stopped')], [$this->kinds(), Standing::stops($this->cool)]);
        $this->assertSame(1, $this->title((string) $admin->id, 'সেবাদাতার নতুন বুকিং বন্ধ হয়েছে'));
        $this->assertSame(0, DB::table('service_bills')->count());

        // The pauses end by themselves, the stop does not.
        $this->travel(8)->days();
        $this->assertSame(2, RatingJob::run()['ended']);
        $this->assertSame([0, __('service_rating.standing.stopped')], [$this->title((string) $owner->id, 'আবার নতুন বুকিং আসবে'), Standing::stops($this->cool)]);
    }

    public function test_a_pause_is_over_by_its_clock_and_the_next_month_begins_anew(): void
    {
        $this->rules(['calloff_free' => 0]);
        $this->fallen();
        $this->travel(1)->minutes();
        $this->fallen();
        $this->assertNotNull(Standing::stops($this->cool));
        $this->travel(3)->days();
        $this->travel(1)->hours();
        $this->assertNull(Standing::stops($this->cool));
        $this->assertTrue($this->cool->isBookable());
        $this->assertSame([1, 0], [RatingJob::run()['ended'], RatingJob::run()['ended']]);
        $this->assertSame(1, $this->title((string) $this->cool->business->owner_id, 'আবার নতুন বুকিং আসবে'));
        $this->at('2026-12-31 23:59');
        $this->assertSame(2, Marks::used($this->id()));
        $this->at('2027-01-01 00:01');
        $this->assertSame(0, Marks::used($this->id()));
        // Steps of three months ago lead no further.
        $this->at('2027-04-10 10:00');
        $this->assertSame(__('service_rating.next.warning'), Standing::next($this->cool)['then']);
    }

    public function test_not_coming_counts_twice_and_only_once(): void
    {
        $b = $this->job('confirmed');
        $this->at('2026-12-28 12:30');
        $this->asBuyer()->mine('no_show', $b)->assertSessionHasNoErrors();
        $this->mine('no_show', $b);
        $mark = ServiceMark::query()->sole();
        $this->assertSame(['provider', 'no_show', 2, 'counted', 2], [$mark->side, $mark->kind, $mark->weight, $mark->state, Marks::used($this->id())]);
        $this->asProvider();
        $this->get(route('panel.service_ratings.index'))->assertOk()->assertSee(__('service_rating.marks.weight', ['count' => '২']));
        // By HisabDali it does not count.
        $c = $this->booking(['day' => '2026-12-30']);
        Bookings::confirm((string) $this->cool->business_id, $c->number, $this->cool->business->owner);
        BoardActs::open($c->number, 'ক্রেতা ফোন করেছেন', $admin = $this->admin());
        $d = $this->booking(['day' => '2026-12-31']);
        Bookings::confirm((string) $this->cool->business_id, $d->number, $this->cool->business->owner);
        BoardActs::cancel($d->number, 'ক্রেতা ফোন করেছেন', $admin);
        $this->assertSame(1, ServiceMark::query()->count());
    }

    public function test_the_buyer_asked_for_it_or_did_not(): void
    {
        $this->rules(['calloff_free' => 0]);
        $mark = $this->fallen('buyer_asked', user: $this->buyer);
        $this->assertSame(['excused', 0, []], [$mark->state, Marks::used($this->id()), $this->kinds()]);
        $page = route('services.booking', $mark->booking->number);
        $this->asBuyer()->get($page)->assertOk()->assertSee(__('service_rating.asked.no'));
        $deny = route('services.booking.not_asked', $mark->booking->number);
        $this->asBuyer(User::factory()->create())->post($deny)->assertNotFound();
        $this->asBuyer()->post($deny)->assertSessionHasNoErrors();
        $this->post($deny)->assertSessionHasErrors();
        $this->assertSame(['counted', 1, ['warning']], [$mark->refresh()->state, Marks::used($this->id()), $this->kinds()]);
        $this->assertSame(1, $this->title((string) $this->cool->business->owner_id, 'ক্রেতা জানিয়েছেন তিনি মানা করেননি'));
        $this->get($page)->assertOk()->assertDontSee(__('service_rating.asked.no'));

        $late = $this->fallen('buyer_asked', '2026-12-31', $this->buyer);
        $this->travel(8)->days();
        $this->asBuyer()->post(route('services.booking.not_asked', $late->booking->number))->assertSessionHasErrors();
        $this->assertSame('excused', $late->refresh()->state);
    }

    public function test_objecting_and_taking_away_ends_what_followed(): void
    {
        $this->rules(['calloff_free' => 0]);
        $first = $this->fallen();
        $this->travel(1)->minutes();
        $second = $this->fallen(day: '2026-12-31');
        $this->assertSame(['warning', 'pause'], $this->kinds());
        $admin = $this->admin();
        $owner = $this->asProvider();
        $to = route('panel.service_ratings.object', $second->id);
        $this->post($to, ['objection' => 'না'])->assertSessionHasErrors('objection');
        $this->post($to, ['objection' => 'ক্রেতা ফোন ধরেননি, রাস্তা বন্ধ ছিল'])->assertSessionHasNoErrors();
        $this->post($to, ['objection' => 'আবার বলছি শুনুন'])->assertSessionHasErrors('objection');
        $this->asProvider($this->cold);
        $this->post(route('panel.service_ratings.object', $first->id), ['objection' => 'এটা আমার নয়'])->assertNotFound();
        $this->assertSame(1, $this->title((string) $admin->id, 'একটা আপত্তি এসেছে'));

        $this->signInAdmin(['support']);
        $this->get(route('admin.service_ratings.index'))->assertOk()->assertSee('রাস্তা বন্ধ ছিল')->assertDontSee(__('service_rating.admin.take_help'));
        $this->post(route('admin.service_ratings.mark_take', $second->id), ['note' => 'ঠিক বলেছেন'])->assertForbidden();
        $this->admin();
        $this->post(route('admin.service_ratings.mark_keep', $first->id), ['note' => 'কেউ বলেনি কিছু'])->assertSessionHas('error');
        $this->post(route('admin.service_ratings.mark_take', $second->id), ['note' => 'রাস্তা সত্যিই বন্ধ ছিল'])->assertSessionHas('success');
        $this->post(route('admin.service_ratings.mark_take', $second->id), ['note' => 'আবার চাপা হলো'])->assertSessionHas('error');
        $this->assertSame(['taken', 1, null], [$second->refresh()->state, Marks::used($this->id()), Standing::stops($this->cool)]);
        // The word before it stays; the next one leads to the first pause, not the second.
        $this->assertSame([false, true], StandingStep::query()->orderBy('begun_at')->pluck('void')->all());
        $this->assertSame(__('service_rating.next.pause', ['days' => '৩']), Standing::next($this->cool)['then']);
        $this->assertSame(1, $this->title((string) $owner->id, 'গোনা থেকে তুলে নেওয়া হয়েছে'));
        $this->asProvider();
        $this->get(route('panel.service_ratings.index'))->assertOk()->assertSee('রাস্তা সত্যিই বন্ধ ছিল');

        // An objection that does not hold; then too late for one.
        $third = $this->fallen(day: '2026-12-29');
        $this->asProvider();
        $this->post(route('panel.service_ratings.object', $third->id), ['objection' => 'এটাও ঠিক নয়'])->assertSessionHasNoErrors();
        $this->admin();
        $this->post(route('admin.service_ratings.mark_keep', $third->id), ['note' => 'ক্রেতার সাথে কথা হয়েছে'])->assertSessionHas('success');
        $this->assertSame(['kept', 2], [$third->refresh()->stateKey(), Marks::used($this->id())]);
        $this->travel(15)->days();
        $this->assertFalse(Marks::mayObject($first));
    }

    public function test_a_buyer_who_is_never_there_only_hears_of_it(): void
    {
        $owner = $this->cool->business->owner;
        $this->cool->forceFill(['at_once' => 9])->save();
        $jobs = collect(range(1, 3))->map(fn () => $this->job('confirmed'));
        $this->at('2026-12-28 11:30');
        foreach ($jobs->take(2) as $b) {
            Jobs::depart((string) $this->cool->business_id, $b->number, $owner);
            Jobs::absent((string) $this->cool->business_id, $b->number, $owner, 'nobody_home');
        }
        $this->assertSame([0, ['absent' => 2, 'late' => 0, 'often' => false]], [$this->title((string) $this->buyer->id, 'সেবাদাতারা এটা দেখবেন'), Marks::ofBuyer((string) $this->buyer->id)]);

        // The third time a late cancel: the page says before that it counts; it costs nothing.
        $third = $jobs->last();
        $page = route('services.booking', $third->number);
        $this->asBuyer()->get($page)->assertOk()->assertSee('দেরিতে বাতিল হিসেবে গোনা হবে');
        $this->post(route('services.booking.cancel', $third->number), ['reason' => 'plans', 'charge' => 0])->assertSessionHasNoErrors();
        $this->assertSame([['absent' => 2, 'late' => 1, 'often' => true], 1, 0], [Marks::ofBuyer((string) $this->buyer->id), $this->title((string) $this->buyer->id, 'সেবাদাতারা এটা দেখবেন'), DB::table('service_bills')->count()]);
        $this->assertSame(0, Marks::used($this->id()));
        $words = 'আগে ২ বার বাসায় পাওয়া যায়নি, ১ বার দেরিতে বাতিল করেছেন';
        $mine = route('account.service_ratings');
        $this->get($mine)->assertOk()->assertSee($words);
        $this->get(route('services.booking', $jobs->first()->number))->assertOk()->assertSee(__('service_rating.marks.kinds.absent'));

        // They can still book, and only who is asked sees it.
        $new = $this->booking(['day' => '2026-12-30']);
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $new->number))->assertOk()->assertSee($words);

        // It was a mistake: HisabDali takes one away.
        $mark = ServiceMark::query()->where('kind', 'absent')->first();
        $this->asBuyer(User::factory()->create())->post(route('account.service_ratings.object', $mark->id), ['objection' => 'আমি বাসায় ছিলাম'])->assertNotFound();
        $this->asBuyer()->post(route('account.service_ratings.object', $mark->id), ['objection' => 'আমি বাসায় ছিলাম, বেল নষ্ট'])->assertSessionHasNoErrors();
        $this->admin();
        $this->get(route('admin.service_ratings.index', ['status' => 'objections']))->assertOk()->assertSee('বেল নষ্ট')->assertSee(__('service_rating.marks.sides.buyer'));
        $this->post(route('admin.service_ratings.mark_take', $mark->id), ['note' => 'বেল নষ্ট ছিল'])->assertSessionHas('success');
        $this->assertFalse(Marks::ofBuyer((string) $this->buyer->id)['often']);
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $new->number))->assertOk()->assertDontSee(__('service_rating.provider.buyer_call'));
        $this->assertSame(1, $this->title((string) $this->buyer->id, 'গোনা থেকে তুলে নেওয়া হয়েছে'));
        $this->travel(61)->days();
        $this->assertSame(['absent' => 0, 'late' => 0, 'often' => false], Marks::ofBuyer((string) $this->buyer->id));
    }

    public function test_a_cancel_in_time_or_because_nobody_came_is_none(): void
    {
        $this->cool->forceFill(['at_once' => 9])->save();
        $early = $this->job('confirmed');
        $late = $this->job('confirmed');
        Bookings::cancel($this->buyer, $early->number, 'plans');
        $this->at('2026-12-28 12:05');
        // Its time came an hour ago and nobody has set off.
        Bookings::cancel($this->buyer, $late->number, 'plans');
        $open = $this->booking(['day' => '2026-12-30']);
        Bookings::cancel($this->buyer, $open->number, 'plans');
        $this->assertSame(0, ServiceMark::query()->count());
    }

    public function test_the_admin_can_have_it_only_counted_or_only_said(): void
    {
        $this->rules(['calloff_free' => 0, 'calloff_do' => 'nothing']);
        $this->fallen();
        $this->assertSame([1, [], __('service_rating.next.nothing')], [Marks::used($this->id()), $this->kinds(), Standing::next($this->cool)['then']]);
        $this->rules(['calloff_free' => 0, 'calloff_do' => 'warn']);
        $this->fallen();
        $this->fallen(day: '2026-12-31');
        $this->assertSame([['warning', 'warning'], null], [$this->kinds(), Standing::stops($this->cool)]);
        // A free visit under a warranty counts for nothing.
        $b = $this->booking(['day' => '2026-12-29']);
        $b->forceFill(['parent_id' => ServiceBooking::query()->whereKeyNot($b->id)->value('id')])->save();
        Marks::calledOff($b, $b->asks()->sole(), 'ill');
        $this->assertSame(3, Marks::used($this->id()));
    }
}
