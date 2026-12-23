<?php

namespace App\Modules\ServiceBookings\Tests;

use App\Models\User;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Models\ServiceSms;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Support\ServiceSmsSender;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\Sms\Support\LogSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M81.05 The provider's yes and no, the minutes to answer, and the buyer who picks another one. Added by hand (batch 22). */
class AnswerBookingTest extends TestCase
{
    use BookingTestSetup, RefreshDatabase;

    private const MOBILE = ['০১৭৫৫৬৬৭৭৮৮', '01755667788', '+8801755667788'];

    private function panel(string $what, ServiceBooking $b, array $data = [])
    {
        return $this->post(route('panel.service_bookings.'.$what, $b->number), $data);
    }

    /** @param list<string> $texts */
    private function hides(string $html, array $texts): void
    {
        foreach ($texts as $text) {
            $this->assertStringNotContainsString($text, $html);
        }
    }

    public function test_the_provider_sees_who_and_where_only_after_confirming(): void
    {
        $b = $this->booking(['problem' => 'গ্যাস নেই মনে হয়, ০১৭১২-৩৪৫৬৭৮ নম্বরে কল দিন', 'photos' => []]);
        $this->asBuyer()->send(['slot' => '16-18', 'photos' => [$this->picture()]])->assertSessionHasNoErrors();
        $with = ServiceBooking::query()->where('slot', '16-18')->sole();
        $photo = $with->photos()->sole();
        $owner = $this->asProvider();
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee($b->number)->assertSee(__('service_booking.panel.left', ['count' => '৩০']))->assertSee('করিম')->assertDontSee('উদ্দিন')->assertDontSee('কলেজ রোড');
        $page = $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('করিম')->assertSee('গ্যাস নেই')->assertSee('সাভার')->assertSee('৳৫০০');
        $this->hides($page->getContent(), [...self::MOBILE, 'উদ্দিন', 'কলেজ রোড', '৩৪৫৬৭৮', 'service_booking.']);
        $this->get(route('panel.service_bookings.photo', [$with->number, $photo->getKey()]))->assertOk();

        $this->panel('confirm', $b)->assertSessionHasNoErrors()->assertSessionHas('success');
        $b->refresh();
        $this->assertSame(['confirmed', 'confirmed', (string) $owner->getKey()], [$b->state, $b->asks()->sole()->result, (string) $b->asks()->sole()->answered_by]);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('মো. করিম উদ্দিন')->assertSee('কলেজ রোড')->assertSee('০১৭৫৫৬৬৭৭৮৮');
        $this->withSession(['locale' => 'en'])->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('I cannot go')->assertDontSee('service_booking.');
        $this->withSession(['locale' => 'en'])->get(route('panel.service_bookings.index'))->assertOk()->assertSee('Coming jobs')->assertDontSee('service_booking.');
        $this->assertSame(1, $this->heard($this->buyer, 'service.for_buyer'));
        $log = DB::table('audit_logs')->where('event', 'commerce.service.booking.confirmed')->sole();
        $this->hides(json_encode($log, JSON_UNESCAPED_UNICODE), [...self::MOBILE, 'করিম', 'কলেজ']);
        $this->assertSame((string) $this->cool->business_id, (string) $log->business_id);

        // The buyer now has the number of the provider, and loses it after cancelling; so does the provider.
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee('tel:'.$owner->localMobile(), false);
        $this->post(route('services.booking.cancel', $b->number), ['reason' => 'plans'])->assertSessionHasNoErrors();
        $this->get(route('services.booking', $b->number))->assertOk()->assertDontSee('tel:', false)->assertSee(__('service_booking.show.now.cancelled'));
        $this->assertSame([ServiceBooking::CANCELLED, 'plans', 'left'], [$b->refresh()->state, $b->close_reason, $b->asks()->sole()->result]);
        $this->asProvider();
        $this->assertSame(1, DB::table('notifications')->where('user_id', $owner->getKey())->where('channel', 'in_app')->where('title', 'ক্রেতা বুকিং বাতিল করেছেন')->count());
        $page = $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_booking.panel.gone'));
        $this->hides($page->getContent(), [...self::MOBILE, 'করিম', 'কলেজ রোড', 'গ্যাস নেই']);
        $this->panel('confirm', $b)->assertSessionHasErrors('booking');
    }

    public function test_a_no_sends_the_buyer_to_somebody_else_at_that_ones_price(): void
    {
        $b = $this->booking();
        $this->asProvider();
        $this->panel('decline', $b, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->panel('decline', $b, ['reason' => 'ill'])->assertSessionHasErrors('reason');
        $this->panel('decline', $b, ['reason' => 'far'])->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::PICK, 'declined', 'far', null], [$b->refresh()->state, $b->asks()->sole()->result, $b->asks()->sole()->reason, $b->answer_by]);

        $page = $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_booking.reasons.far'))->assertSee('ঠান্ডা ঘর')->assertSee('৳৬০০');
        $page->assertDontSee('value="'.$this->cool->slug.'"', false);
        $pick = fn ($p, string $seen, string $slot = '11-13') => $this->post(route('services.booking.pick', $b->number), ['provider' => $p->slug, 'day' => '২০২৬-১২-২৮', 'slot' => $slot, 'seen' => [$p->slug => $seen]]);
        $pick($this->cool, '50000-x-50000')->assertSessionHasErrors(['provider' => __('service_booking.errors.said_no')]);
        $pick($this->cold, '50000-x-50000')->assertSessionHasErrors('provider');
        $pick($this->cold, '60000-x-60000')->assertSessionHasNoErrors();
        $pick($this->cold, '60000-x-60000')->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame([ServiceBooking::REQUESTED, 60000, 'ঠান্ডা ঘর', (string) $this->cold->business_id, 2], [$b->state, $b->unit_paisa, $b->provider_name, (string) $b->business_id, $b->asks()->count()]);
        $this->assertSame(1, $this->heard($this->cold->business->owner, 'service.for_provider'));

        // The first one can no longer answer, and sees only the bare facts.
        $this->asProvider();
        $this->panel('confirm', $b)->assertSessionHasErrors(['booking' => __('service_booking.errors.moved_on')]);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('৳৫০০')->assertDontSee('ঠান্ডা ঘর')->assertDontSee('করিম');
        $this->asProvider($this->cold);
        $this->panel('confirm', $b)->assertSessionHasNoErrors();
        $this->assertSame(ServiceBooking::CONFIRMED, $b->refresh()->state);
    }

    public function test_no_answer_in_time_is_late_and_another_time_can_be_picked(): void
    {
        $b = $this->booking();
        $this->travel(29)->minutes();
        $this->assertSame(0, Bookings::run()['late']);
        $this->travel(2)->minutes();
        $this->assertSame(1, Bookings::run()['late']);
        $this->assertSame(0, Bookings::run()['late']);
        $this->assertSame([ServiceBooking::PICK, 'late', 1, 2], [$b->refresh()->state, $b->asks()->sole()->result, $this->heard($this->buyer, 'service.for_buyer'), $this->heard($this->cool->business->owner, 'service.for_provider')]);
        // The slot is free again for others.
        $this->booking(user: User::factory()->create());

        $this->asBuyer()->get(route('services.booking', [$b->number, 'day' => '2026-12-29', 'slot' => '14-16']))->assertOk()->assertSee('value="'.$this->cool->slug.'"', false)->assertSee('মঙ্গলবার, ২৯-১২-২০২৬');
        $this->post(route('services.booking.pick', $b->number), ['provider' => $this->cool->slug, 'day' => '2026-12-29', 'slot' => '14-16', 'seen' => [$this->cool->slug => '50000-x-50000']])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-29', '14-16', '2026-12-29 08:00'], [$b->refresh()->day->toDateString(), $b->slot, $b->starts_at->format('Y-m-d H:i')]);
        // The provider's page tells the time it was asked for each time.
        $this->assertSame(['2026-12-28', '2026-12-29'], $b->asks()->get()->map(fn (BookingAsk $a) => $a->day->toDateString())->all());

        // A page settles what is due without the job.
        $this->travel(40)->minutes();
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_booking.show.why.late', ['provider' => 'কুল কেয়ার']));
        $this->assertSame(ServiceBooking::PICK, $b->refresh()->state);
        $this->asProvider();
        $this->panel('confirm', $b)->assertSessionHasErrors('booking');
    }

    public function test_a_confirmed_one_called_off_and_one_whose_time_has_come(): void
    {
        $b = $this->booking();
        $this->asProvider();
        $this->panel('call_off', $b, ['reason' => 'ill'])->assertSessionHasErrors('booking');
        $this->panel('confirm', $b);
        $this->panel('call_off', $b, ['reason' => 'ill'])->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::PICK, 'called_off', null], [$b->refresh()->state, $b->asks()->sole()->result, $b->confirmed_at]);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertDontSee('কলেজ রোড');
        $kept = $this->booking(['slot' => '16-18']);
        $this->panel('confirm', $kept)->assertSessionHasNoErrors();

        // Nobody picked: it lapses. The confirmed one stays, and the pages say how it is; since batch 23 it can still be called off or cancelled until the work begins.
        $this->travelTo(Carbon::parse('2026-12-28 16:05', 'Asia/Dhaka'));
        $this->assertSame(1, Bookings::run()['lapsed']);
        $this->assertSame([ServiceBooking::LAPSED, ServiceBooking::CONFIRMED], [$b->refresh()->state, $kept->refresh()->state]);
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee(__('service_booking.panel.results.past'));
        $this->get(route('panel.service_bookings.show', $kept->number))->assertOk()->assertSee(__('service_booking.panel.past'));
        $this->asBuyer()->get(route('services.booking', $kept->number))->assertOk()->assertSee(__('service_booking.show.now.confirmed_past', ['provider' => 'কুল কেয়ার', 'when' => 'সোমবার, ২৮-১২-২০২৬, বিকাল ৪টা – ৬টা']))->assertSee(route('services.booking.cancel', $kept->number));
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_booking.show.again'));
        $this->post(route('services.booking.pick', $b->number), ['provider' => $this->cold->slug, 'day' => '2026-12-29', 'slot' => '14-16', 'seen' => []])->assertSessionHasErrors('booking');
        $this->asProvider();
        $this->panel('call_off', $kept, ['reason' => 'ill'])->assertSessionHasNoErrors();
        $this->assertSame(ServiceBooking::PICK, $kept->refresh()->state);
    }

    public function test_the_room_in_a_slot_is_looked_at_again(): void
    {
        $this->cool->forceFill(['at_once' => 2])->save();
        $a = $this->booking();
        $b = $this->booking(user: User::factory()->create());
        try {
            $this->booking(user: User::factory()->create());
            $this->fail('a third booking');
        } catch (BookingException $e) {
            $this->assertSame('taken', $e->reason);
        }
        $by = $this->cool->business->owner;
        Bookings::confirm((string) $this->cool->business_id, $a->number, $by);
        $this->cool->forceFill(['at_once' => 1])->save();
        try {
            Bookings::confirm((string) $this->cool->business_id, $b->number, $by);
            $this->fail('more than it can take');
        } catch (BookingException $e) {
            $this->assertSame('full', $e->reason);
        }
        $this->cool->forceFill(['at_once' => 2, 'state' => Provider::PAUSED])->save();
        try {
            Bookings::confirm((string) $this->cool->business_id, $b->number, $by);
            $this->fail('paused');
        } catch (BookingException $e) {
            $this->assertSame('not_active', $e->reason);
        }
        // Paused by the admin: what waits goes back to the buyer, what is confirmed stays. A closed business loses that too.
        $this->assertSame(1, Bookings::run()['gone']);
        $this->assertSame([ServiceBooking::PICK, ServiceBooking::CONFIRMED], [$b->refresh()->state, $a->refresh()->state]);
        $this->cool->business->forceFill(['status' => 'closed'])->save();
        $this->assertSame(1, Bookings::run()['gone']);
        $this->asBuyer()->get(route('services.booking', $a->number))->assertOk()->assertSee(__('service_booking.show.why.gone', ['provider' => 'কুল কেয়ার']));
    }

    public function test_other_businesses_and_people_without_the_right_are_kept_out(): void
    {
        $b = $this->booking();
        $this->asProvider($this->cold);
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertDontSee($b->number);
        $this->get(route('panel.service_bookings.show', $b->number))->assertNotFound();
        $this->panel('confirm', $b)->assertNotFound();
        $this->signInStaff($this->cool->business, 'viewer');
        $this->panel('confirm', $b)->assertForbidden();
        $this->signInStaff($this->cool->business, 'data_entry');
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee($b->number);
        $this->panel('confirm', $b)->assertSessionHasNoErrors();
        // A shop without the module, and a new repair business without any data.
        $this->signInOwner('retail');
        $this->assertNotSame(200, $this->get(route('panel.service_bookings.index'))->getStatusCode());
        $this->signInOwner('repair');
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee(__('service_booking.panel.no_provider'));
    }

    public function test_sms_go_only_while_the_switch_is_on_and_tell_nothing_that_is_no_longer_so(): void
    {
        $this->booking();
        $this->assertSame(0, ServiceSms::query()->count());
        $this->rules(['sms_new' => 1, 'sms_confirmed' => 1, 'sms_pick' => 1]);
        LogSmsGateway::$sent = [];
        $a = $this->booking(['slot' => '14-16']);
        $by = $this->cool->business->owner;
        $row = ServiceSms::query()->sole();
        $this->assertSame(['new', $by->mobile, 'queued'], [$row->event, $row->mobile, $row->status]);
        $this->hides($row->body, ['করিম', 'কলেজ', '1755667788']);
        $this->assertSame(1, ServiceSmsSender::run()['sent']);
        Bookings::confirm((string) $this->cool->business_id, $a->number, $by);
        $this->assertSame('+8801755667788', ServiceSms::query()->where('event', 'confirmed')->sole()->mobile);
        // Called off before the SMS went: only the newer one is still true.
        Bookings::callOff((string) $this->cool->business_id, $a->number, $by, 'ill');
        $done = ServiceSmsSender::run();
        $this->assertSame([1, 1, 'moved_on'], [$done['sent'], $done['skipped'], ServiceSms::query()->where('status', 'skipped')->sole()->reason]);
        $this->assertLessThanOrEqual(3, ServiceSms::query()->max('segments'));
        $this->assertCount(2, LogSmsGateway::$sent);

        // At night it waits, and there is a daily limit.
        $this->travelTo(Carbon::parse('2026-12-27 23:30', 'Asia/Dhaka'));
        $night = $this->booking(['slot' => '18-20']);
        $this->assertSame('2026-12-28 02:30', $night->answer_by->format('Y-m-d H:i'));
        $this->assertSame(0, array_sum(ServiceSmsSender::run()));
        $this->rules(['sms_new' => 1, 'sms_daily_max' => 0]);
        $this->travelTo(Carbon::parse('2026-12-28 07:01', 'Asia/Dhaka'));
        ServiceSmsSender::run();
        $this->assertSame('daily_limit', ServiceSms::query()->where('service_booking_id', $night->getKey())->sole()->reason);
    }
}
