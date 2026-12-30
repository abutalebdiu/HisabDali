<?php

namespace App\Modules\ServiceOffices\Tests;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceJobs\Support\Quotes;
use App\Modules\ServiceOffices\Models\OfficeRequest;
use App\Modules\ServiceOffices\Support\OfficeException;
use App\Modules\ServiceOffices\Support\OfficeRequests;
use App\Modules\ServiceOffices\Support\Offices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M81.16 Booking for an office: who may ask, who approves, what the provider sees, a price above the limit. Added by hand (batch 48). */
class OfficeBookingTest extends TestCase
{
    use OfficeTestSetup;
    use RefreshDatabase;

    public function test_who_may_approve_books_at_once_with_the_office_on_it(): void
    {
        $this->asBuyer($this->boss)->ask(['quantity' => '২', 'seen' => [$this->cool->slug => '50000-x-100000']])->assertSessionHasNoErrors();
        $b = ServiceBooking::query()->sole();
        $this->assertSame([(string) $this->office->id, (string) $this->gulshan->id, (string) $this->boss->id, (string) $this->boss->id, 'WO-17'], [$b->service_office_id, $b->office_place_id, $b->office_asked_by, $b->user_id, \App\Support\BanglaInput::digits($b->office_reference)]);
        // Place and person come from the office, not from the form.
        $this->assertSame(['বাড়ি ১২, রোড ৩, দোতলা', 'রহমান সাহেব', '+8801755000001'], [$b->address, $b->buyer_name, $b->buyer_mobile]);
        $this->assertSame(0, OfficeRequest::query()->count());

        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('আলো ট্রেডিং')->assertSee('গুলশান শাখা')->assertDontSee('1755000001')->assertDontSee('দোতলা');
        $this->asBuyer($this->boss)->get(route('services.booking', $b->number))->assertOk()->assertSee('আলো ট্রেডিং');
    }

    public function test_a_request_waits_inside_until_somebody_approves(): void
    {
        $this->asBuyer($this->clerk);
        $this->get(route('services.book', [$this->item->slug, 'for' => $this->gulshan->id]))->assertOk()->assertSee('গুলশান শাখা')->assertSee('আগে অফিসের একজন অনুমোদন দেবেন')->assertDontSee('name="address"', false);
        $this->ask(['photos' => [$this->picture()]])->assertRedirect(route('account.service_offices.requests.show', [$this->office, $ask = OfficeRequest::query()->sole()]));
        $this->assertSame([OfficeRequest::WAITING, 50000, 1], [$ask->state, $ask->estimate_paisa, count($ask->photos)]);
        $this->assertSame(0, ServiceBooking::query()->count());
        $this->assertSame([0, 1, 1], [$this->heard($this->cool->business->owner, 'service.for_provider'), $this->heard($this->head, 'service.for_buyer') - 1, $this->heard($this->boss, 'service.for_buyer') - 2]);
        $this->get(route('account.service_offices.requests.show', [$this->office, $ask]))->assertOk()->assertDontSee('/approve');
        $this->post(route('account.service_offices.requests.approve', [$this->office, $ask]), ['seen' => '50000-x-50000'])->assertForbidden();

        // Somebody else cannot even see it.
        $this->asBuyer($this->buyer)->get(route('account.service_offices.requests.show', [$this->office, $ask]))->assertNotFound();

        $this->asBuyer($this->head)->get(route('account.service_offices.requests.show', [$this->office, $ask]))->assertOk()->assertSee('/approve')->assertSee('৳৫০০');
        $this->get(route('account.service_offices.requests.photo', [$this->office, $ask, 0]))->assertOk();
        // The page showed another price.
        $this->post(route('account.service_offices.requests.approve', [$this->office, $ask]), ['seen' => '40000-x-40000'])->assertSessionHasErrors('provider');
        $this->assertSame(OfficeRequest::WAITING, $ask->refresh()->state);
        $this->post(route('account.service_offices.requests.approve', [$this->office, $ask]), ['seen' => '50000-x-50000'])->assertSessionHasNoErrors();
        $b = ServiceBooking::query()->sole();
        $this->assertSame([OfficeRequest::BOOKED, (string) $b->id, (string) $this->head->id, []], [$ask->refresh()->state, $ask->service_booking_id, $ask->answered_by, $ask->photos]);
        $this->assertSame([(string) $this->clerk->id, 'সুমি আক্তার', 1], [$b->user_id, $b->buyer_name, $b->photos()->count()]);
        $this->assertSame(1, $this->heard($this->cool->business->owner, 'service.for_provider'));
        // Pressed twice: one booking.
        $this->assertTrue(OfficeRequests::approve($this->head, (string) $ask->id, '50000-x-50000')->is($b));
        $this->get(route('account.service_offices.bookings.show', [$this->office, $b->number]))->assertOk()->assertSee('সুমি আক্তার');
        $this->get(route('services.booking', $b->number))->assertNotFound();
    }

    public function test_refused_taken_back_and_its_time_over(): void
    {
        [$one, $two, $three] = [$this->wanted($this->clerk), $this->wanted($this->clerk, ['slot' => '14-16']), $this->wanted($this->clerk, ['slot' => '16-18'])];
        $this->asBuyer($this->head)->post(route('account.service_offices.requests.refuse', [$this->office, $one]), ['why' => 'এই মাসে নয়'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('এই মাসে নয়', $this->news($this->clerk, 'service.for_buyer')[1]);
        $this->asBuyer($this->clerk)->post(route('account.service_offices.requests.take_back', [$this->office, $two]))->assertSessionHasNoErrors();
        $this->assertSame(['refused', 'taken_back'], [$one->refresh()->state, $two->refresh()->state]);
        $this->assertSame(0, OfficeRequests::run());
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-28 14:05', 'Asia/Dhaka'));
        $this->assertSame(1, OfficeRequests::run());
        $this->assertSame('lapsed', $three->refresh()->state);
        $this->expectException(OfficeException::class);
        OfficeRequests::approve($this->head, (string) $three->id, null);
    }

    public function test_up_to_the_sum_of_the_office_nobody_is_asked(): void
    {
        Offices::update($this->boss, $this->office, ['approval_above_paisa' => 60000]);
        $this->assertInstanceOf(ServiceBooking::class, $this->wanted($this->clerk));
        // Two at ৳500: ৳1,000 is above ৳600.
        $this->assertInstanceOf(OfficeRequest::class, $this->wanted($this->clerk, ['quantity' => '2', 'slot' => '14-16']));
    }

    public function test_a_price_after_the_visit_above_the_sum_needs_an_approval(): void
    {
        Offices::update($this->boss, $this->office, ['approval_above_paisa' => 100000]);
        $b = $this->begun(user: $this->clerk);
        $small = $this->quote($b, [['labour', 'গ্যাস', '1', 400]], ServiceQuote::SENT);
        $this->assertTrue(OfficeRequests::mayQuote($b, $small->load('lines'), $this->clerk));
        Quotes::approve($this->clerk, $b->number, (string) $small->id);
        $this->assertSame(ServiceQuote::APPROVED, $small->refresh()->state);

        // ৳500 + ৳400 + ৳200 is above ৳1,000.
        $big = $this->quote($b, [['part', 'পাইপ', '1', 200]], ServiceQuote::SENT);
        $this->asBuyer($this->clerk)->get(route('services.booking', $b->number))->assertOk()->assertSee('এই দামে অফিসের একজনের অনুমোদন লাগবে')->assertDontSee('/quotes/'.$big->id.'/yes');
        $this->post(route('services.job.quote_yes', [$b->number, $big->id]))->assertSessionHasErrors('quote');
        $this->assertSame(ServiceQuote::SENT, $big->refresh()->state);
        $this->asBuyer($this->buyer)->post(route('account.service_offices.bookings.quote_yes', [$this->office, $b->number, $big->id]))->assertNotFound();
        $this->asBuyer($this->head)->get(route('account.service_offices.bookings.show', [$this->office, $b->number]))->assertOk()->assertSee('৳১,১০০');
        $this->post(route('account.service_offices.bookings.quote_yes', [$this->office, $b->number, $big->id]))->assertSessionHasNoErrors();
        $this->assertSame([ServiceQuote::APPROVED, (string) $this->head->id], [$big->refresh()->state, $big->answered_by]);
    }

    public function test_another_provider_at_more_than_was_approved_needs_a_new_request(): void
    {
        $ask = $this->wanted($this->clerk);
        $b = OfficeRequests::approve($this->head, (string) $ask->id);
        Bookings::decline((string) $this->cool->business_id, $b->number, $this->cool->business->owner, 'busy');
        // ঠান্ডা ঘর asks ৳600, approved was ৳500.
        $this->asBuyer($this->clerk)->post(route('services.booking.pick', $b->number), ['day' => '2026-12-28', 'slot' => '11-13', 'provider' => $this->cold->slug, 'seen' => [$this->cold->slug => '60000-x-60000']])->assertSessionHasErrors('provider');
        $this->assertSame('pick', $b->refresh()->state);
        Offices::update($this->boss, $this->office, ['approval_above_paisa' => 60000]);
        $this->assertSame('requested', Bookings::pick($this->clerk, $b->number, $this->cold->slug, '2026-12-28', '11-13')->state);
    }

    public function test_nobody_books_for_an_office_that_is_not_theirs(): void
    {
        $this->asBuyer()->ask()->assertSessionHasErrors('for');
        $this->asBuyer($this->head)->ask()->assertSessionHasErrors('for');
        $this->assertSame([0, 0], [ServiceBooking::query()->count(), OfficeRequest::query()->count()]);
        Offices::pause($this->office, 'কাগজ দেখা দরকার');
        $this->asBuyer($this->boss)->ask()->assertSessionHasErrors('for');
        $this->expectException(OfficeException::class);
        $this->wanted($this->boss);
    }

    public function test_bookings_of_an_office_do_not_use_up_the_own_ones(): void
    {
        config(['hisabdali.services.booking.open_per_person' => 1, 'hisabdali.services.offices.open_per_office' => 2]);
        $this->wanted($this->boss);
        $this->wanted($this->boss, ['slot' => '14-16']);
        $this->assertSame(0, Bookings::openOf((string) $this->boss->id)->count());
        $this->booking(['slot' => '16-18'], $this->boss);
        $this->expectException(BookingException::class);
        $this->wanted($this->boss, ['slot' => '18-20']);
    }

    public function test_the_contact_of_the_place_is_at_the_door_and_sees_the_code(): void
    {
        $guard = $this->somebody('গেটের করিম', '+8801755000009');
        $this->join($guard, ['ask']);
        $place = $this->place('মিরপুর শাখা', 'বাড়ি ১, রোড ২, নিচতলা', $guard);
        $this->asBuyer($this->boss)->get(route('services.book', [$this->item->slug, 'for' => $place->id]))->assertOk()->assertSee('গেটের করিম');
        $this->ask(['at_door' => 'place'], $place)->assertSessionHasNoErrors();
        $b = ServiceBooking::query()->sole();
        $this->assertSame(['গেটের করিম', '+8801755000009', (string) $this->boss->id], [$b->buyer_name, $b->buyer_mobile, $b->user_id]);
        Bookings::confirm((string) $this->cool->business_id, $b->number, $this->cool->business->owner);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-28 10:30', 'Asia/Dhaka'));
        \App\Modules\ServiceJobs\Support\Jobs::depart((string) $this->cool->business_id, $b->number, $this->cool->business->owner);
        $code = \App\Support\Display::digits((string) \App\Modules\ServiceJobs\Support\JobCodes::forBuyer($b->refresh(), 'start'));
        $this->asBuyer($guard)->get(route('account.service_offices.bookings.show', [$this->office, $b->number]))->assertOk()->assertSee($code);
        // Who approves sees the booking, not the code.
        $this->asBuyer($this->head)->get(route('account.service_offices.bookings.show', [$this->office, $b->number]))->assertOk()->assertDontSee('id="code"', false);
        $this->asBuyer($this->clerk)->get(route('account.service_offices.bookings.show', [$this->office, $b->number]))->assertNotFound();
        $this->assertSame(0, DB::table('audit_logs')->where('summary', 'like', '%নিচতলা%')->count());
        // They leave: whoever booked is at the door.
        \App\Modules\ServiceOffices\Support\OfficePeople::leave($guard, $this->office);
        $this->assertSame(['রহমান সাহেব', '+8801755000001'], [$b->refresh()->buyer_name, $b->buyer_mobile]);
    }
}
