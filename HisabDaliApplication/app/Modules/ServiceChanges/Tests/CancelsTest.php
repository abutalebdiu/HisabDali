<?php

namespace App\Modules\ServiceChanges\Tests;

use App\Models\User;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Tests\BookingTestSetup;
use App\Modules\ServiceChanges\Support\Cancels;
use App\Modules\ServiceChanges\Support\Moves;
use App\Modules\ServiceProviders\Support\Availability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M81.08 What a cancel costs and when it costs nothing; that it is read before; and that who owes one books nothing new. Added by hand (batch 23). */
class CancelsTest extends TestCase
{
    use BookingTestSetup, RefreshDatabase;

    private const FEE = ['cancel_fee_on' => 1, 'cancel_paisa' => 10000, 'cancel_free_hours' => 2];

    private function confirmed(array $over = []): ServiceBooking
    {
        $b = $this->booking($over);

        return Bookings::confirm((string) $this->cool->business_id, $b->number, $this->cool->business->owner)->refresh();
    }

    private function cancelled(ServiceBooking $b, ?int $charge = null): TestResponse
    {
        return $this->asBuyer()->post(route('services.booking.cancel', $b->number), ['reason' => 'plans'] + ($charge === null ? [] : ['charge' => $charge]));
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse($time, 'Asia/Dhaka'));
    }

    public function test_it_costs_nothing_while_the_admin_has_not_switched_it_on(): void
    {
        $b = $this->confirmed();
        // Switched on later: the booking keeps the rules it was made with.
        $this->rules(self::FEE);
        $this->at('2026-12-28 10:30');
        $this->assertSame(0, Cancels::charge($b));
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_changes.cancel.free'))->assertDontSee('৳১০০.০০');
        $this->cancelled($b)->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::CANCELLED, 'plans', 0], [$b->refresh()->state, $b->close_reason, ServiceBill::query()->count()]);
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_changes.cancel.was_free'));
        $this->cancelled($b)->assertSessionHasNoErrors();
    }

    public function test_after_the_free_hours_the_sum_is_read_first_and_becomes_a_bill(): void
    {
        $this->rules(self::FEE);
        $this->asBuyer()->get(route('services.book', $this->item->slug))->assertOk()->assertSee(Cancels::promise())->assertSee('৳১০০.০০');
        $b = $this->confirmed();
        $page = route('services.booking', $b->number);
        $this->at('2026-12-28 09:00');
        $this->assertSame(0, Cancels::charge($b));
        $this->get($page)->assertOk()->assertSee('২৮-১২-২০২৬, ০৯:০০ পর্যন্ত বাতিল ফ্রি');
        $this->at('2026-12-28 09:01');
        $this->assertSame(10000, Cancels::charge($b));
        // The page was opened while it was still free: nobody pays what they have not read.
        $this->cancelled($b, 0)->assertSessionHasErrors(['booking' => __('service_changes.errors.costs_now', ['amount' => '৳১০০.০০'])]);
        $this->cancelled($b)->assertSessionHasErrors('booking');
        $this->assertSame([ServiceBooking::CONFIRMED, 0], [$b->refresh()->state, ServiceBill::query()->count()]);
        $this->get($page)->assertOk()->assertSee('এখন বাতিল করলে ৳১০০.০০ দিতে হবে')->assertSee('name="charge" value="10000"', false);
        $this->cancelled($b, 10000)->assertSessionHasNoErrors();
        $this->cancelled($b, 10000)->assertSessionHasNoErrors();
        $bill = ServiceBill::query()->sole();
        $this->assertSame([ServiceBooking::CANCELLED, 'cancel', 10000, 0, (string) $this->cool->business_id, (string) $this->buyer->getKey()], [$b->refresh()->state, $bill->kind, $bill->total_paisa, $bill->commission_paisa, (string) $bill->business_id, (string) $bill->user_id]);
        $this->assertTrue(Availability::hasRoom($this->cool, '2026-12-28', '11-13'));
        $this->get($page)->assertOk()->assertDontSee(__('service_changes.cancel.was_free'));
        $log = DB::table('audit_logs')->where('event', 'commerce.service.cancel.charged')->sole();
        $this->assertSame((string) $this->cool->business_id, (string) $log->business_id);
        $this->assertStringNotContainsString('1755667788', json_encode($log));
    }

    public function test_who_owes_one_books_nothing_new_until_it_is_settled(): void
    {
        $this->rules(self::FEE);
        $b = $this->confirmed();
        $this->at('2026-12-28 10:00');
        $this->cancelled($b, 10000)->assertSessionHasNoErrors();
        $new = ['day' => '2026-12-30'];
        $this->send($new)->assertSessionHasErrors('booking');
        $this->get(route('services.book', $this->item->slug))->assertOk()->assertSee(__('service_changes.owed_link'))->assertSee(route('services.booking', $b->number));
        $this->assertSame(1, ServiceBooking::query()->count());
        // Somebody else is not touched by it.
        $this->booking($new, User::factory()->create());
        Bills::letOff(ServiceBill::query()->sole(), 10000, 'পুরোনো ক্রেতা', (string) $this->cool->business->owner->getKey());
        $this->get(route('services.book', $this->item->slug))->assertOk()->assertDontSee(__('service_changes.owed_link'));
        $this->send(['day' => '2026-12-31'])->assertSessionHasNoErrors();
        $this->assertSame(2, ServiceBooking::query()->where('user_id', $this->buyer->getKey())->count());
    }

    public function test_what_is_the_providers_doing_never_costs_the_buyer(): void
    {
        $this->rules(self::FEE);
        $id = (string) $this->cool->business_id;
        $owner = $this->cool->business->owner;
        // Not confirmed.
        $asked = $this->booking(['slot' => '09-11']);
        $this->at('2026-12-28 08:29');
        $this->assertSame(0, Cancels::charge($asked->forceFill(['state' => ServiceBooking::REQUESTED])));
        // Called off: the buyer has to pick again.
        $this->at('2026-12-27 08:00');
        $off = $this->confirmed();
        Bookings::callOff($id, $off->number, $owner, 'ill');
        $this->at('2026-12-28 10:30');
        $this->assertSame(0, Cancels::charge($off->refresh()));
        $this->cancelled($off, 0)->assertSessionHasNoErrors();

        // The provider asked for another time, and got it.
        $this->at('2026-12-28 08:00');
        $b = $this->confirmed(['slot' => '14-16']);
        $this->at('2026-12-28 12:30');
        $this->assertSame(10000, Cancels::charge($b));
        $move = Moves::propose($id, $b->number, $owner, '2026-12-28', '16-18', 'running_late');
        $this->assertSame(0, Cancels::charge($b));
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_changes.cancel.free_moved', ['provider' => 'কুল কেয়ার']));
        Moves::refuse($this->buyer, $b->number, (string) $move->getKey());
        $this->assertSame(10000, Cancels::charge($b->refresh()));
        $again = Moves::propose($id, $b->number, $owner, '2026-12-28', '18-20', 'running_late');
        Moves::agree($this->buyer, $b->number, (string) $again->getKey());
        $this->at('2026-12-28 17:00');
        $this->assertSame(0, Cancels::charge($b->refresh()));
        $this->assertSame('18-20', $b->slot);
    }

    public function test_nobody_came_and_on_the_way_and_begun(): void
    {
        $this->rules(self::FEE);
        $b = $this->confirmed();
        $this->at('2026-12-28 11:30');
        $this->assertSame(10000, Cancels::charge($b));
        $this->at('2026-12-28 12:01');
        $this->assertSame(0, Cancels::charge($b));
        $this->asBuyer()->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_changes.cancel.free_late', ['provider' => 'কুল কেয়ার']));

        $b->forceFill(['state' => ServiceBooking::ON_THE_WAY, 'on_the_way_at' => now()])->save();
        $this->assertSame(10000, Cancels::charge($b));
        $this->at('2026-12-28 13:01');
        $this->assertSame(0, Cancels::charge($b));

        $b->forceFill(['state' => ServiceBooking::STARTED, 'started_at' => now()])->save();
        $this->assertFalse(Cancels::may($b));
        $this->cancelled($b, 10000)->assertSessionHasErrors(['booking' => __('service_changes.errors.begun')]);
        $this->get(route('services.booking', $b->number))->assertOk()->assertDontSee(route('services.booking.cancel', $b->number));
        $b->forceFill(['state' => ServiceBooking::ON_THE_WAY, 'started_at' => null])->save();
        $this->cancelled($b, 0)->assertSessionHasNoErrors();
        $this->assertSame([ServiceBooking::CANCELLED, 0], [$b->refresh()->state, ServiceBill::query()->count()]);
    }

    public function test_others_cannot_and_the_words_are_there_in_english(): void
    {
        $this->rules(self::FEE);
        $b = $this->confirmed();
        $this->asBuyer(User::factory()->create())->post(route('services.booking.cancel', $b->number), ['charge' => 10000])->assertNotFound();
        $this->at('2026-12-28 10:00');
        $en = fn (string $url) => $this->withSession(['locale' => 'en'])->get($url)->assertOk()->assertDontSee('service_changes.')->assertDontSee('service_booking.');
        $this->asBuyer();
        $en(route('services.booking', $b->number))->assertSee('If you cancel now you pay ৳100.00');
        $this->cancelled($b, 10000)->assertSessionHasNoErrors();
        $en(route('services.book', $this->item->slug))->assertSee('is still owed for cancelling booking');
        try {
            Cancels::mayBook((string) $this->buyer->getKey());
            $this->fail('owes');
        } catch (BookingException $e) {
            $this->assertStringContainsString($b->number, $e->userMessage());
        }
    }
}
