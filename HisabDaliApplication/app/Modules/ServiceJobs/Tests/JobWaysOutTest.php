<?php

namespace App\Modules\ServiceJobs\Tests;

use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceJobs\Support\JobException;
use App\Modules\ServiceJobs\Support\Jobs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M81.06 Nobody came, nobody at home, called off late, nobody wrote anything. Added by hand (batch 23). */
class JobWaysOutTest extends TestCase
{
    use JobTestSetup, RefreshDatabase;

    public function test_nobody_came_and_the_buyer_picks_another_day(): void
    {
        $b = $this->job();
        $this->at('2026-12-28 11:50');
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertDontSee(route('services.job.no_show', $b->number));
        $this->mine('no_show', $b)->assertSessionHasErrors(['job' => __('service_job.errors.no_show_early', ['time' => '২৮-১২-২০২৬, ১২:০০'])]);
        $this->at('2026-12-28 12:01');
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(route('services.job.no_show', $b->number));
        $this->mine('no_show', $b)->assertSessionHasNoErrors();
        $this->mine('no_show', $b)->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame([ServiceBooking::PICK, BookingAsk::NO_SHOW, 1, 0], [$b->state, $b->asks()->sole()->result, $this->title((string) $this->cool->business->owner->getKey(), 'ক্রেতা জানিয়েছেন, কেউ যাননি'), JobCode::query()->count()]);

        // The time is past, and still there are three days to pick.
        $this->assertSame(0, Bookings::run()['lapsed']);
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_booking.show.why.no_show', ['provider' => 'কুল কেয়ার']))->assertSee('৩১-১২-২০২৬, ১২:০১')->assertSee('value="'.$this->cool->slug.'"', false);
        $this->post(route('services.booking.pick', $b->number), ['provider' => $this->cold->slug, 'day' => '2026-12-29', 'slot' => '14-16', 'seen' => [$this->cold->slug => '60000-x-60000']])->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::REQUESTED, '2026-12-29', null, 60000], [$b->refresh()->state, $b->day->toDateString(), $b->pick_until, $b->unit_paisa]);
        // The provider that did not come sees nothing of the buyer.
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_booking.panel.results.no_show'))->assertDontSee('করিম')->assertDontSee('কলেজ রোড');
    }

    public function test_the_second_provider_starts_afresh(): void
    {
        $b = $this->job('on_the_way');
        $this->at('2026-12-28 13:01');
        Jobs::noShow($this->buyer, $b->number);
        Bookings::pick($this->buyer, $b->number, $this->cold->slug, '2026-12-29', '11-13');
        [$id, $by] = [(string) $this->cold->business_id, $this->cold->business->owner];
        Bookings::confirm($id, $b->number, $by);
        $this->at('2026-12-29 10:30');
        Jobs::depart($id, $b->number, $by);
        $this->assertSame(2, $this->title((string) $this->buyer->getKey(), 'সেবাদাতা রওনা দিয়েছেন'));
        $this->assertSame(1, JobCode::query()->count());
    }

    public function test_after_three_days_without_a_pick_it_closes(): void
    {
        $b = $this->job();
        $this->at('2026-12-28 12:01');
        Jobs::noShow($this->buyer, $b->number);
        $this->at('2026-12-31 12:00');
        $this->assertSame(0, Bookings::run()['lapsed']);
        $this->at('2026-12-31 12:02');
        try {
            Bookings::pick($this->buyer, $b->number, $this->cold->slug, '2027-01-02', '14-16');
            $this->fail('too late');
        } catch (BookingException $e) {
            $this->assertSame('state', $e->reason);
        }
        $this->assertSame(ServiceBooking::LAPSED, $b->refresh()->state);
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_booking.show.now.lapsed_no_pick'));
    }

    public function test_not_while_the_provider_is_on_the_way_within_the_slot(): void
    {
        $b = $this->job('on_the_way');
        $this->at('2026-12-28 12:30');
        $this->asBuyer();
        $this->mine('no_show', $b)->assertSessionHasErrors(['job' => __('service_job.errors.on_the_way_now', ['time' => '২৮-১২-২০২৬, ১৩:০০'])]);
        $this->at('2026-12-28 13:01');
        $this->mine('no_show', $b)->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::PICK, null], [$b->refresh()->state, $b->on_the_way_at]);
        // And cancelling is free then.
        $this->post(route('services.booking.cancel', $b->number))->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::CANCELLED, 0], [$b->refresh()->state, ServiceBill::query()->count()]);
        // Nothing of the kind once the work has begun.
        $c = $this->booking(['day' => '2026-12-29']);
        $id = (string) $this->cool->business_id;
        Bookings::confirm($id, $c->number, $this->cool->business->owner);
        $this->at('2026-12-29 11:00');
        $this->code($c, JobCode::START);
        Jobs::start($id, $c->number, $this->cool->business->owner, ['code' => $this->code($c, JobCode::START)]);
        $this->at('2026-12-29 14:00');
        $this->mine('no_show', $c)->assertSessionHasErrors('booking');
    }

    public function test_the_provider_finds_nobody_at_home(): void
    {
        $b = $this->job('on_the_way');
        $this->asProvider();
        $this->work('absent', $b, ['absent' => 'nobody_home'])->assertSessionHasErrors('job');
        $this->at('2026-12-28 11:20');
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(route('panel.service_work.absent', $b->number));
        $this->work('absent', $b)->assertSessionHasErrors('absent');
        $this->work('absent', $b, ['absent' => 'nobody_home'])->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame([ServiceBooking::CANCELLED, 'provider', 'absent', BookingAsk::LEFT, 'nobody_home', 0], [$b->state, $b->closed_by, $b->close_reason, $b->asks()->sole()->result, $b->asks()->sole()->reason, ServiceBill::query()->count()]);
        $this->assertSame(1, $this->title((string) $this->buyer->getKey(), 'সেবাদাতা আপনাকে পাননি'));
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_booking.panel.results.absent'))->assertSee(__('service_job.absent.nobody_home'))->assertDontSee('কলেজ রোড');
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_booking.show.now.cancelled_absent', ['provider' => 'কুল কেয়ার']))->assertDontSee('tel:', false);
        $this->withSession(['locale' => 'en'])->get(route('services.booking', $b->number))->assertOk()->assertSee('did not find you')->assertDontSee('service_booking.show');
    }

    public function test_the_provider_can_call_it_off_on_the_way_but_not_after_the_start(): void
    {
        $b = $this->job('on_the_way');
        $this->at('2026-12-28 11:30');
        $this->asProvider();
        $this->post(route('panel.service_bookings.call_off', $b->number), ['reason' => 'transport'])->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::PICK, BookingAsk::CALLED_OFF, '2026-12-31 11:30'], [$b->refresh()->state, $b->asks()->sole()->result, $b->pick_until->setTimezone('Asia/Dhaka')->format('Y-m-d H:i')]);
        $this->assertSame(1, $this->title((string) $this->buyer->getKey(), 'সেবাদাতা আসতে পারবেন না'));
    }

    public function test_nobody_wrote_anything_a_reminder_and_then_it_closes(): void
    {
        $b = $this->job();
        $owner = (string) $this->cool->business->owner->getKey();
        $this->at('2026-12-28 14:59');
        $this->assertSame(0, Bookings::run()['reminded']);
        $this->at('2026-12-28 15:00');
        $this->assertSame(1, Bookings::run()['reminded']);
        $this->assertSame(0, Bookings::run()['reminded']);
        $this->assertSame([1, 1], [$this->title((string) $this->buyer->getKey(), 'কাজটা কি হয়েছে?'), $this->title($owner, 'কাজটার অবস্থা লিখুন')]);
        $this->asProvider();
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee(__('service_booking.panel.today').' (১)')->assertSee($b->number);
        $this->at('2026-12-31 12:59');
        $this->assertSame(0, Bookings::run()['expired']);
        $this->at('2026-12-31 13:00');
        $this->assertSame(1, Bookings::run()['expired']);
        $b->refresh();
        $this->assertSame([ServiceBooking::LAPSED, 'system', 'untouched', BookingAsk::LEFT], [$b->state, $b->closed_by, $b->close_reason, $b->asks()->sole()->result]);
        $this->assertSame([1, 1], [$this->title((string) $this->buyer->getKey(), 'বুকিং নিজে থেকে বন্ধ হয়েছে'), $this->title($owner, 'বুকিং নিজে থেকে বন্ধ হয়েছে')]);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_booking.panel.results.untouched'));
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee('নিজে থেকে বন্ধ হয়েছে');
    }

    public function test_nothing_closes_before_both_were_told_a_day_ahead(): void
    {
        // As with the bookings of before this batch: days old, and nobody was reminded.
        $b = $this->job();
        $this->at('2027-01-05 10:00');
        $done = Bookings::run();
        $this->assertSame([1, 0, ServiceBooking::CONFIRMED], [$done['reminded'], $done['expired'], $b->refresh()->state]);
        $this->at('2027-01-06 10:01');
        $this->assertSame([1, ServiceBooking::LAPSED], [Bookings::run()['expired'], $b->refresh()->state]);
    }

    public function test_a_begun_job_is_reminded_every_day_and_never_closes(): void
    {
        $b = $this->job('started');
        $owner = (string) $this->cool->business->owner->getKey();
        $this->at('2026-12-28 14:59');
        $this->assertSame(0, Bookings::run()['reminded']);
        $this->at('2026-12-28 15:00');
        $this->assertSame(1, Bookings::run()['reminded']);
        $this->at('2026-12-29 14:00');
        $this->assertSame(0, Bookings::run()['reminded']);
        $this->at('2026-12-29 15:01');
        $this->assertSame(1, Bookings::run()['reminded']);
        $this->assertSame([2, 0], [$this->title($owner, 'কাজ শেষ লেখা হয়নি'), $this->title((string) $this->buyer->getKey(), 'কাজটা কি হয়েছে?')]);
        $this->at('2027-01-20 15:00');
        $this->assertSame([0, ServiceBooking::STARTED], [Bookings::run()['expired'], $b->refresh()->state]);
    }

    public function test_a_step_that_does_not_fit_is_refused(): void
    {
        $b = $this->job();
        $id = (string) $this->cool->business_id;
        $by = $this->cool->business->owner;
        foreach ([fn () => Jobs::finish($id, $b->number, $by), fn () => Jobs::absent($id, $b->number, $by, 'other')] as $do) {
            try {
                $do();
                $this->fail('not yet');
            } catch (BookingException $e) {
                $this->assertSame('state', $e->reason);
            }
        }
        $this->expectException(JobException::class);
        Jobs::absent($id, $b->number, $by, 'no reason of the list');
    }
}
