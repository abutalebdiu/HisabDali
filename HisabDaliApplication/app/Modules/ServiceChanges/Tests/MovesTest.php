<?php

namespace App\Modules\ServiceChanges\Tests;

use App\Models\User;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Models\ServiceSms;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Tests\BookingTestSetup;
use App\Modules\ServiceChanges\Models\ServiceMove;
use App\Modules\ServiceChanges\Support\Moves;
use App\Modules\ServiceProviders\Support\Availability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M81.08 Another time for a booking: at once, asked by the buyer, asked by the provider; both slots held; how often and until when. Added by hand (batch 23). */
class MovesTest extends TestCase
{
    use BookingTestSetup, RefreshDatabase;

    private function ask(ServiceBooking $b, string $time): TestResponse
    {
        return $this->asBuyer()->post(route('services.booking.time.ask', $b->number), ['time' => $time]);
    }

    private function offer(ServiceBooking $b, string $day, string $slot, string $why = 'ill'): TestResponse
    {
        $this->asProvider();

        return $this->post(route('panel.service_changes.offer', $b->number), ['day' => $day, 'slot' => $slot, 'why' => $why]);
    }

    private function buyerSays(ServiceBooking $b, string $what): TestResponse
    {
        return $this->asBuyer()->post(route('services.booking.time.answer', [$b->number, $this->last($b)->getKey(), $what]));
    }

    private function providerSays(ServiceBooking $b, string $what): TestResponse
    {
        $this->asProvider();

        return $this->post(route('panel.service_changes.answer', [$b->number, $this->last($b)->getKey(), $what]));
    }

    private function last(ServiceBooking $b): ServiceMove
    {
        return ServiceMove::query()->where('service_booking_id', $b->getKey())->orderByDesc('asked_at')->orderByDesc('id')->firstOrFail();
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function at(ServiceBooking $b): array
    {
        $b->refresh();

        return [$b->state, $b->day->toDateString(), $b->slot];
    }

    private function confirmed(array $over = []): ServiceBooking
    {
        $b = $this->booking($over);

        return Bookings::confirm((string) $this->cool->business_id, $b->number, $this->cool->business->owner)->refresh();
    }

    private function titles(User $user): array
    {
        return DB::table('notifications')->where('user_id', $user->getKey())->where('channel', 'in_app')->orderBy('created_at')->orderBy('id')->pluck('title')->all();
    }

    public function test_before_the_yes_the_time_changes_at_once_and_the_minutes_begin_anew(): void
    {
        $b = $this->booking();
        $this->travel(25)->minutes();
        $page = $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_changes.buyer.title'))->assertSee('value="2026-12-29|14-16"', false);
        $page->assertDontSee('value="2026-12-28|11-13"', false);
        $this->ask($b, '2026-12-29|14-16')->assertSessionHasNoErrors()->assertSessionHas('status', __('service_changes.done.moved'));
        $this->ask($b, '2026-12-29|14-16')->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::REQUESTED, '2026-12-29', '14-16'], $this->at($b));
        $this->assertSame([1, '2026-12-29 08:00', '2026-12-29 10:00', '2026-12-27 02:55', 50000], [$b->moves, $b->starts_at->format('Y-m-d H:i'), $b->ends_at->format('Y-m-d H:i'), $b->answer_by->format('Y-m-d H:i'), $b->unit_paisa]);
        $ask = $b->asks()->sole();
        $this->assertSame(['2026-12-29', '14-16', BookingAsk::WAITING, true], [$ask->day->toDateString(), $ask->slot, $ask->result, $ask->answer_by->eq($b->answer_by)]);
        $this->assertSame('ক্রেতা বুকিংয়ের সময় বদলেছেন', $this->titles($this->cool->business->owner)[1]);
        // The old slot is free again, the new one is taken.
        $this->assertTrue(Availability::isFree($this->cool, '2026-12-28', '11-13'));
        $this->assertFalse(Availability::isFree($this->cool, '2026-12-29', '14-16'));

        // The provider had the page with the old time open.
        $this->asProvider();
        $this->post(route('panel.service_bookings.confirm', $b->number), ['at' => '2026-12-28|11-13'])->assertSessionHasErrors('booking');
        $this->assertSame(ServiceBooking::REQUESTED, $b->refresh()->state);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('value="2026-12-29|14-16"', false)->assertSee(__('service_changes.panel.by_buyer'));
        $this->post(route('panel.service_bookings.confirm', $b->number), ['at' => '2026-12-29|14-16'])->assertSessionHasNoErrors();
        $this->assertSame(ServiceBooking::CONFIRMED, $b->refresh()->state);
    }

    public function test_after_the_yes_the_provider_has_to_agree_and_both_slots_are_held(): void
    {
        $this->rules(['sms_moved' => 1]);
        $b = $this->confirmed();
        $this->ask($b, '2026-12-29|14-16')->assertSessionHasNoErrors()->assertSessionHas('status', __('service_changes.done.asked'));
        $this->ask($b, '2026-12-29|14-16')->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::CONFIRMED, '2026-12-28', '11-13'], $this->at($b));
        $this->assertSame([0, 1], [$b->moves, ServiceMove::query()->count()]);
        $this->assertFalse(Availability::isFree($this->cool, '2026-12-28', '11-13'));
        $this->assertFalse(Availability::isFree($this->cool, '2026-12-29', '14-16'));
        $this->assertFalse(Availability::hasRoom($this->cool, '2026-12-29', '14-16'));
        $this->ask($b, '2026-12-30|14-16')->assertSessionHasErrors('time');
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_changes.buyer.take_back'));

        $this->asProvider($this->cold);
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertDontSee(__('service_changes.panel.asked'));
        $this->asProvider();
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee(__('service_changes.panel.asked'));
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_changes.panel.asked'))->assertSee('মঙ্গলবার, ২৯-১২-২০২৬');
        // The buyer cannot say yes to the own question.
        $this->buyerSays($b, 'agree')->assertSessionHasErrors('booking');
        $this->providerSays($b, 'agree')->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::CONFIRMED, '2026-12-29', '14-16'], $this->at($b));
        $this->assertSame([1, '2026-12-29'], [$b->moves, $b->asks()->sole()->day->toDateString()]);
        $this->assertTrue(Availability::isFree($this->cool, '2026-12-28', '11-13'));
        $this->assertSame('নতুন সময় ঠিক হয়েছে', last($this->titles($this->buyer)));
        $sms = ServiceSms::query()->sole();
        $this->assertSame(['moved', '+8801755667788'], [$sms->event, $sms->mobile]);
        $this->assertStringContainsString('মঙ্গলবার, ২৯-১২-২০২৬', $sms->body);
        $this->assertSame(['requested', 'confirmed', 'move_asked', 'move_yes'], $b->steps()->pluck('action')->all());
        $log = DB::table('audit_logs')->where('event', 'commerce.service.move.agreed')->sole();
        $this->assertSame((string) $this->cool->business_id, (string) $log->business_id);
        $this->providerSays($b, 'agree')->assertSessionHasErrors('booking');
    }

    public function test_a_no_a_late_answer_and_a_question_taken_back_leave_the_old_time(): void
    {
        $b = $this->confirmed();
        $this->ask($b, '2026-12-29|14-16');
        $this->providerSays($b, 'refuse')->assertSessionHasNoErrors();
        $this->assertSame('আগের সময়ই থাকল', last($this->titles($this->buyer)));
        $this->ask($b, '2026-12-29|14-16')->assertSessionHasErrors(['time' => __('service_changes.errors.said_no')]);

        $this->ask($b, '2026-12-29|16-18')->assertSessionHasNoErrors();
        $this->buyerSays($b, 'take_back')->assertSessionHasNoErrors();
        $this->assertSame(ServiceMove::TAKEN_BACK, $this->last($b)->state);
        $this->assertTrue(Availability::isFree($this->cool, '2026-12-29', '16-18'));

        $this->ask($b, '2026-12-29|18-20')->assertSessionHasNoErrors();
        $this->travel(31)->minutes();
        // Its time is over: the slot is free, before any job has run.
        $this->assertTrue(Availability::isFree($this->cool, '2026-12-29', '18-20'));
        $heard = count($this->titles($this->buyer));
        $this->providerSays($b, 'agree')->assertSessionHasErrors(['booking' => __('service_changes.errors.late')]);
        $this->assertSame([ServiceMove::LATE, $heard + 1], [$this->last($b)->state, count($this->titles($this->buyer))]);
        $this->assertSame(0, Moves::run()['ended']);
        $this->assertSame([ServiceBooking::CONFIRMED, '2026-12-28', '11-13'], $this->at($b));
        $this->assertSame(0, $b->moves);

        $this->ask($b, '2026-12-30|18-20')->assertSessionHasNoErrors();
        $this->travel(31)->minutes();
        $this->assertSame([1, 0], [Moves::run()['ended'], Moves::run()['ended']]);
        $this->assertSame('move_late', $b->steps()->get()->last()->action);
    }

    public function test_how_often_and_until_when(): void
    {
        $this->rules(['moves_max' => 1, 'moves_hours' => 3]);
        $b = $this->booking();
        $this->rules(['moves_max' => 0]);
        // The rules of the day of booking count.
        $this->ask($b, '2026-12-28|14-16')->assertSessionHasNoErrors();
        $this->ask($b, '2026-12-28|16-18')->assertSessionHasErrors(['time' => __('service_changes.errors.often', ['count' => '১'])]);
        $this->assertSame([ServiceBooking::REQUESTED, '2026-12-28', '14-16'], $this->at($b));
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_changes.errors.often', ['count' => '১']))->assertDontSee('name="time"', false);

        $this->rules(['moves_max' => 2, 'moves_hours' => 3]);
        $soon = $this->confirmed(['slot' => '18-20', 'day' => '2026-12-27']);
        $this->travelTo(Carbon::parse('2026-12-27 15:00', 'Asia/Dhaka'));
        $this->assertNull(Moves::whyNot($soon));
        $this->travelTo(Carbon::parse('2026-12-27 15:01', 'Asia/Dhaka'));
        $this->ask($soon, '2026-12-29|14-16')->assertSessionHasErrors('time');

        // No changes at all where the admin says so.
        $this->rules(['moves_max' => 0]);
        $none = $this->booking(['day' => '2026-12-30']);
        $this->ask($none, '2026-12-31|14-16')->assertSessionHasErrors(['time' => __('service_changes.errors.off')]);
        $this->get(route('services.booking', $none->number))->assertOk()->assertDontSee(__('service_changes.buyer.title'));
    }

    public function test_a_provider_is_not_asked_again_and_again(): void
    {
        $this->rules(['moves_max' => 1]);
        $b = $this->confirmed();
        foreach (['14-16', '16-18', '18-20'] as $slot) {
            $this->ask($b, '2026-12-29|'.$slot)->assertSessionHasNoErrors();
            $this->providerSays($b, 'refuse')->assertSessionHasNoErrors();
        }
        $this->ask($b, '2026-12-30|14-16')->assertSessionHasErrors(['time' => __('service_changes.errors.many_asks')]);
    }

    public function test_a_time_that_is_not_free_or_makes_no_sense_is_refused(): void
    {
        $b = $this->booking();
        $other = $this->booking(['day' => '2026-12-29', 'slot' => '14-16'], User::factory()->create());
        foreach (['', 'কাল', '2026-12-29', '2026-02-31|14-16', '2026-12-29|16-14'] as $wrong) {
            $this->ask($b, $wrong)->assertSessionHasErrors('time');
        }
        foreach (['2026-12-29|14-16', '2026-12-26|14-16', '2027-12-29|14-16', '2026-12-29|07-09', '2026-12-28|11-13'] as $taken) {
            $this->ask($b, $taken)->assertSessionHasErrors('time');
        }
        $this->assertSame([ServiceBooking::REQUESTED, '2026-12-28', '11-13'], $this->at($b));
        $this->assertSame(0, ServiceMove::query()->count());

        // Somebody else's booking, and a page without an account.
        $this->ask($other, '2026-12-30|14-16')->assertNotFound();
        $this->asProvider($this->cold);
        $this->post(route('panel.service_changes.offer', $b->number), ['day' => '2026-12-30', 'slot' => '14-16', 'why' => 'ill'])->assertNotFound();
    }

    public function test_the_provider_asks_and_the_buyer_decides(): void
    {
        $b = $this->booking();
        $this->offer($b, '2026-12-29', '14-16')->assertSessionHasErrors('booking');
        Bookings::confirm((string) $this->cool->business_id, $b->number, $this->cool->business->owner);
        $this->offer($b, '', '')->assertSessionHasErrors(['day', 'slot']);
        $this->offer($b, '2026-12-28', '11-13')->assertSessionHasErrors('day');
        $this->offer($b, '২০২৬-১২-২৯', '14-16')->assertSessionHasNoErrors();
        $this->offer($b, '2026-12-29', '14-16')->assertSessionHasNoErrors();
        $this->offer($b, '2026-12-30', '14-16')->assertSessionHasErrors('day');
        $this->assertSame(1, ServiceMove::query()->count());
        // Three hours for the buyer, counted while people are awake.
        $this->assertSame('2026-12-27 05:00', $this->last($b)->answer_by->format('Y-m-d H:i'));
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_changes.buyer.yes'))->assertSee(__('service_booking.reasons.ill'))->assertSee('মঙ্গলবার, ২৯-১২-২০২৬');
        $this->get(route('account.bookings'))->assertOk()->assertSee(__('service_changes.buyer.offer', ['provider' => 'কুল কেয়ার']));
        $this->buyerSays($b, 'refuse')->assertSessionHasNoErrors();
        $this->get(route('account.bookings'))->assertOk()->assertDontSee(__('service_changes.buyer.offer', ['provider' => 'কুল কেয়ার']));
        $this->assertSame([ServiceBooking::CONFIRMED, '2026-12-28', '11-13'], $this->at($b));
        $this->assertSame('আগের সময়ই থাকল', last($this->titles($this->cool->business->owner)));

        $this->offer($b, '2026-12-30', '09-11')->assertSessionHasNoErrors();
        $this->providerSays($b, 'agree')->assertSessionHasErrors('booking');
        $this->buyerSays($b, 'agree')->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::CONFIRMED, '2026-12-30', '09-11'], $this->at($b));
        // It does not count for the buyer's own two.
        $this->assertSame(0, $b->moves);
        $this->offer($b, '2026-12-30', '14-16')->assertSessionHasNoErrors();
        $this->providerSays($b, 'take_back')->assertSessionHasNoErrors();
        $this->assertSame(ServiceMove::TAKEN_BACK, $this->last($b)->state);
    }

    public function test_a_question_ends_with_the_booking_it_belongs_to(): void
    {
        $b = $this->confirmed();
        $this->offer($b, '2026-12-29', '14-16');
        Bookings::callOff((string) $this->cool->business_id, $b->number, $this->cool->business->owner, 'ill');
        // The slot is free at once; the job writes down that the question is over.
        $this->assertTrue(Availability::isFree($this->cool, '2026-12-29', '14-16'));
        $heard = count($this->titles($this->cool->business->owner));
        $this->buyerSays($b, 'agree')->assertSessionHasErrors('booking');
        $this->assertSame(1, Moves::run()['ended']);
        $this->assertSame([ServiceMove::DROPPED, $heard], [$this->last($b)->state, count($this->titles($this->cool->business->owner))]);
    }

    public function test_the_room_is_looked_at_again_when_it_is_agreed(): void
    {
        $this->cool->forceFill(['at_once' => 2])->save();
        $b = $this->confirmed();
        $this->ask($b, '2026-12-29|14-16')->assertSessionHasNoErrors();
        $this->booking(['day' => '2026-12-29', 'slot' => '14-16'], User::factory()->create());
        $this->cool->forceFill(['at_once' => 1])->save();
        $this->providerSays($b, 'agree')->assertSessionHasErrors(['booking' => __('service_changes.errors.full')]);
        $this->assertSame([ServiceBooking::CONFIRMED, '2026-12-28', '11-13'], $this->at($b));
    }

    public function test_who_may_and_every_word_in_english(): void
    {
        $b = $this->confirmed();
        $this->ask($b, '2026-12-29|14-16');
        $this->signInStaff($this->cool->business, 'viewer');
        $this->post(route('panel.service_changes.answer', [$b->number, $this->last($b)->getKey(), 'agree']))->assertForbidden();
        $en = function (string $url, bool $panel) {
            $panel ? $this->asProvider() : $this->asBuyer();
            $page = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->assertDontSee('service_changes.')->assertDontSee('service_booking.');
            $this->withSession(['locale' => 'bn']);

            return $page;
        };
        $site = route('services.booking', $b->number);
        $panel = route('panel.service_bookings.show', $b->number);
        $en($site, false)->assertSee('You asked for another time');
        $en($panel, true)->assertSee('The buyer asks for another time');
        $this->providerSays($b, 'agree')->assertSessionHasNoErrors();
        $en($site, false)->assertSee('How the time changed');
    }
}
