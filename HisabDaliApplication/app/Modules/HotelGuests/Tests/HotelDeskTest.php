<?php

namespace App\Modules\HotelGuests\Tests;

use App\Modules\HotelGuests\Database\Seeders\HotelGuestDemo;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Support\Guests;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M69.03 The desk: who comes and leaves, the check-in with the guests, and taking it back. Added by hand (batch 41). */
class HotelDeskTest extends TestCase
{
    use GuestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGuests();
    }

    public function test_the_desk_shows_who_comes_leaves_and_is_here(): void
    {
        $this->clean($this->get(route('panel.hotel_desk.index')))->assertSee('আজ কারো আসার কথা নেই');
        Rooms::dirty($this->hotel, [$this->room('101')], $this->by);
        $stay = $this->stay();
        $late = $this->stay(['arrive_on' => '2026-12-28', 'leave_on' => '2026-12-30', 'rooms' => [$this->room('102')]]);
        $this->stay(['arrive_on' => '2027-01-05', 'leave_on' => '2027-01-06']);
        $page = $this->clean($this->get(route('panel.hotel_desk.index')));
        $page->assertSee('২৮-১২-২০২৬ আসার কথা ছিল')->assertSee('রুম ১০১ এখনো পরিষ্কার চিহ্ন দেওয়া হয়নি')->assertSee(route('panel.hotel_desk.form', $stay))->assertSee(route('panel.hotel_desk.form', $late));
        // No sum on the desk.
        $page->assertDontSee('৩,০০০')->assertDontSee('৬,০০০');

        Guests::checkIn($stay, ['adults' => 2, 'children' => 0, 'guests' => [$this->row()]], $this->by);
        $this->clock('2026-12-31 09:00');
        $page = $this->clean($this->get(route('panel.hotel_desk.index')));
        $page->assertSeeInOrder(['আজ যাবেন', 'করিম সাহেব', 'রুম ১০১', 'এখন আছেন', 'করিম সাহেব']);
        $this->clock('2027-01-01 09:00');
        $this->clean($this->get(route('panel.hotel_desk.index')))->assertSee('৩১-১২-২০২৬ যাওয়ার কথা ছিল');
    }

    public function test_the_check_in_writes_the_guests_encrypted(): void
    {
        $stay = $this->stay();
        $page = $this->clean($this->get(route('panel.hotel_desk.form', $stay)));
        $page->assertSee('value="করিম সাহেব"', false)->assertSee('আইনজীবী যাচাই করছেন')->assertDontSee('name="number"', false)->assertDontSee('type="file"', false)->assertDontSee('[number]', false);

        // In Bangla digits; the third row is empty and left out.
        $this->post(route('panel.hotel_desk.checkin', $stay), ['adults' => '২', 'children' => '১', 'guests' => [$this->row(), $this->row(['name' => 'সালমা বেগম', 'relation' => 'স্ত্রী']), ['name' => '', 'age_group' => 'adult', 'nationality' => 'bd']]])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.hotel_stays.show', $stay));
        $stay = $stay->fresh();
        $this->assertSame([HotelStay::IN, 2, 1], [$stay->state, $stay->adults, $stay->children]);
        $guests = Guests::of($stay);
        $this->assertSame(['করিম সাহেব', 'সালমা বেগম'], $guests->map->name()->all());
        [$first, $second] = [$guests[0], $guests[1]];
        $this->assertSame([true, (string) $this->karim->id, 'nid', true], [$first->is_first, (string) $first->party_id, $first->seen_kind, $first->seen_same]);
        // The name of who booked is not kept twice.
        $this->assertArrayNotHasKey('name', (array) json_decode((string) $first->data, true));
        $this->assertSame('29-12-2026 11:00', $first->in_at->setTimezone('Asia/Dhaka')->format('d-m-Y H:i'));
        $this->assertSame(['স্ত্রী', null], [$second->words()['relation'], $second->party_id]);

        $this->assertDoesNotMatchRegularExpression('/সালমা|রাজশাহী|টেকনাফ|স্ত্রী/u', $this->everything());

        // Two presses: once.
        $this->get(route('panel.hotel_desk.form', $stay))->assertRedirect(route('panel.hotel_stays.show', $stay));
        $this->post(route('panel.hotel_desk.checkin', $stay), ['adults' => '2', 'guests' => [$this->row()]])->assertSessionHasNoErrors();
        $this->assertSame(2, HotelGuest::query()->count());
    }

    public function test_a_number_or_picture_is_refused_with_one_calm_line(): void
    {
        $stay = $this->stay();
        $to = route('panel.hotel_desk.checkin', $stay);
        $from = route('panel.hotel_desk.form', $stay);

        foreach ([['number' => self::NID], ['front' => $this->picture()], ['nid' => self::NID], ['guests' => [$this->row(['number' => self::NID])]], ['guests' => [$this->row(['front' => $this->picture()])]]] as $more) {
            $this->from($from)->post($to, $more + ['adults' => '2', 'guests' => [$this->row()]])->assertRedirect($from)->assertSessionHasErrors(['form' => __('hotel_papers.closed')]);
        }

        // Nor hidden in the words, in either digits.
        foreach (['from' => 'রাজশাহী ১২৩৪ ৫০৯৮ ৭৬', 'to' => self::NID, 'name' => 'করিম 01711-555222', 'relation' => 'ভাই ০১৭১১৫৫৫২২২'] as $box => $words) {
            $this->from($from)->post($to, ['adults' => '2', 'guests' => [$this->row([$box => $words])]])->assertSessionHasErrors("guests.0.$box");
        }

        // Nor with dots or strokes between them, or in Arabic digits.
        foreach (['করিম 123.450.9876', 'করিম 12/34/50/98/76', 'করিম ١٢٣٤٥٠٩٨٧٦'] as $name) {
            $this->from($from)->post($to, ['adults' => '2', 'guests' => [$this->row(['name' => $name])]])->assertSessionHasErrors('guests.0.name');
        }

        $this->assertSame([0, HotelStay::BOOKED], [HotelGuest::query()->count(), $stay->fresh()->state]);
        $this->assertStringNotContainsString(self::NID, $this->everything());

        // Also while the gate is open the desk does not take it: a paper has its own page.
        $this->openGate();
        $this->from($from)->post($to, ['number' => self::NID, 'adults' => '2', 'guests' => [$this->row()]])->assertSessionHasErrors(['form' => __('hotel_papers.errors.own_page')]);
    }

    public function test_a_refused_form_comes_back_filled_in_and_no_name_stands_readable_in_the_session(): void
    {
        $stay = $this->stay();
        $form = route('panel.hotel_desk.form', $stay);
        $this->from($form)->post(route('panel.hotel_desk.checkin', $stay), ['adults' => '', 'guests' => [$this->row(['number' => self::NID]), $this->row(['name' => 'সালমা বেগম'])]])->assertRedirect($form)->assertSessionHasErrors('adults');
        $kept = (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE);
        $this->assertDoesNotMatchRegularExpression('/সালমা|রাজশাহী|'.self::NID.'/u', $kept);
        $this->clean($this->get($form))->assertSee('সালমা বেগম')->assertDontSee(self::NID);
        $this->assertStringNotContainsString('সালমা', (string) json_encode(session()->except(['_old_input']), JSON_UNESCAPED_UNICODE));

        // One row more, without the script.
        $this->post(route('panel.hotel_desk.checkin', $stay), ['more' => '1', 'adults' => '2', 'guests' => [$this->row(), $this->row(['name' => 'সালমা বেগম'])]])->assertRedirect($form)->assertSessionHasNoErrors();
        $this->clean($this->get($form))->assertSee('guests[2][name]', false)->assertSee('সালমা বেগম');
        $this->assertSame(0, HotelGuest::query()->count());
    }

    public function test_the_first_guest_is_needed_and_more_than_fit_is_asked_about(): void
    {
        $stay = $this->stay();
        $go = fn (array $with) => $this->from(route('panel.hotel_desk.form', $stay))->post(route('panel.hotel_desk.checkin', $stay), $with + ['adults' => '2', 'guests' => [$this->row()]]);
        $go(['guests' => [$this->row(['name' => ''])]])->assertSessionHasErrors('guests.0.name');
        $go(['guests' => [$this->row(), $this->row(['name' => ''])]])->assertSessionHasErrors('guests.1.name');
        $go(['guests' => [$this->row(['nationality' => 'other'])]])->assertSessionHasErrors('guests.0.country');
        $go(['guests' => [$this->row(['room_id' => $this->room('201')])]])->assertSessionHasErrors('guests.0.room_id');
        $go(['adults' => '1', 'guests' => [$this->row(), $this->row(['name' => 'সালমা বেগম'])]])->assertSessionHasErrors('adults');
        // 101 holds three.
        $go(['adults' => '4'])->assertSessionHasErrors('fits');
        $this->clean($this->followingRedirects()->from(route('panel.hotel_desk.form', $stay))->post(route('panel.hotel_desk.checkin', $stay), ['adults' => '4', 'guests' => [$this->row()]]))->assertSee('name="fits"', false);
        $this->assertSame([HotelStay::BOOKED, 2, 0], [$stay->fresh()->state, $stay->fresh()->adults, HotelGuest::query()->count()]);
        $go(['adults' => '4', 'fits' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([HotelStay::IN, 4], [$stay->fresh()->state, $stay->fresh()->adults]);
    }

    public function test_guests_can_be_written_before_they_come(): void
    {
        $stay = $this->stay(['arrive_on' => '2026-12-30', 'leave_on' => '2027-01-01']);
        $this->post(route('panel.hotel_guests.store', $stay), $this->row(['name' => 'আবুল হাসান']))->assertSessionHasNoErrors();
        $guest = $this->guest('আবুল হাসান');
        $this->assertSame([true, null], [$guest->is_first, $guest->in_at]);
        // Not before the day of the booking.
        $this->from(route('panel.hotel_desk.form', $stay))->post(route('panel.hotel_desk.checkin', $stay), ['adults' => '2', 'guests' => [$this->row(['id' => $guest->id])]])->assertSessionHas('error');
        $this->assertNull($guest->fresh()->in_at);

        $this->get(route('panel.hotel_desk.form', $stay));
        $this->clock('2026-12-31 08:30');
        $this->clean($this->get(route('panel.hotel_desk.form', $stay)))->assertSee('আবুল হাসান')->assertSee('name="day"', false);
        // Came yesterday, written today.
        $this->post(route('panel.hotel_desk.checkin', $stay), ['day' => '2026-12-30', 'adults' => '2', 'guests' => [$this->row(['id' => $guest->id, 'name' => 'আবুল হাসান'])]])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-30', $this->guest('আবুল হাসান')->in_at->setTimezone('Asia/Dhaka')->toDateString());
        $this->assertSame(1, HotelGuest::query()->count());
    }

    /** Somebody at the door: the form of the booking, filled with today, then the check-in at once. */
    public function test_who_comes_without_a_booking_is_booked_and_checked_in(): void
    {
        $page = $this->clean($this->get(route('panel.hotel_desk.index')));
        $page->assertSee(e(route('panel.hotel_stays.create', ['from' => '2026-12-29', 'nights' => 1, 'desk' => 1])), false);
        $this->get(route('panel.hotel_stays.create', ['from' => '2026-12-29', 'nights' => 1, 'desk' => 1]))->assertOk()->assertSee('name="desk"', false);
        $answer = $this->post(route('panel.hotel_stays.store'), ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->karim->id, 'arrive_on' => '2026-12-29', 'nights' => '1', 'rooms' => [$this->room('101') => ['on' => '1']], 'adults' => '1', 'children' => '0', 'asked_by' => 'desk', 'desk' => '1'])->assertSessionHasNoErrors();
        $answer->assertRedirect(route('panel.hotel_desk.form', HotelStay::query()->sole()));
    }

    public function test_a_check_in_by_mistake_is_taken_back_the_same_day_only(): void
    {
        $stay = $this->came();
        $this->post(route('panel.hotel_desk.undo', $stay))->assertSessionHasNoErrors();
        $this->assertSame([HotelStay::BOOKED, 2, 0], [$stay->fresh()->state, HotelGuest::query()->count(), HotelGuest::query()->whereNotNull('in_at')->count()]);

        // Something is billed: food that was written on the room.
        $stay = Guests::checkIn($stay->fresh(), ['adults' => 2, 'children' => 0, 'guests' => [$this->row()]], $this->by);
        $sale = $this->sale($stay);
        $this->from(route('panel.hotel_stays.show', $stay))->post(route('panel.hotel_desk.undo', $stay))->assertSessionHas('error', __('hotel_desk.errors.undo_billed'));
        $this->assertSame(HotelStay::IN, $stay->fresh()->state);
        DB::table('vouchers')->where('id', $sale)->delete();

        $this->clock('2026-12-30 10:00');
        $this->post(route('panel.hotel_desk.undo', $stay))->assertSessionHas('error');
        $this->assertSame(HotelStay::IN, $stay->fresh()->state);
    }

    public function test_who_may_do_what_and_whose_hotel_it_is(): void
    {
        $stay = $this->stay();
        $this->only(['service.hotel.guest.view', 'service.hotel.booking.view']);
        $this->clean($this->get(route('panel.hotel_desk.index')))->assertDontSee(route('panel.hotel_desk.form', $stay));
        $this->get(route('panel.hotel_desk.form', $stay))->assertForbidden();
        $this->post(route('panel.hotel_desk.checkin', $stay), ['adults' => '2', 'guests' => [$this->row()]])->assertForbidden();
        $this->post(route('panel.hotel_desk.undo', $stay))->assertForbidden();
        $this->only(['service.hotel.booking.view']);
        $this->get(route('panel.hotel_desk.index'))->assertForbidden();
        $this->get(route('panel.hotel_guests.index'))->assertForbidden();

        // Another hotel.
        $guest = (string) $this->guestOf($stay)->id;
        $this->signInOwner('hotel');
        $this->get(route('panel.hotel_desk.form', $stay))->assertNotFound();
        $this->post(route('panel.hotel_desk.checkin', $stay), ['adults' => '2', 'guests' => [$this->row()]])->assertNotFound();
        $this->get(route('panel.hotel_guests.edit', $guest))->assertNotFound();
        $this->get(route('panel.hotel_guests.paper', $guest))->assertNotFound();
        $this->get(route('panel.hotel_desk.index'))->assertOk()->assertDontSee('করিম সাহেব');
        $this->assertSame(HotelStay::BOOKED, $stay->fresh()->state);
    }

    public function test_the_demo_is_filled_once(): void
    {
        $in = $this->stay(['children' => 1]);
        Stays::checkIn($in, $this->by);
        HotelGuestDemo::fill($this->hotel, $this->by);
        HotelGuestDemo::fill($this->hotel, $this->by);
        $this->assertSame(['করিম সাহেব', 'নমুনা অতিথি নিপা', 'নমুনা শিশু তুলি'], Guests::of($in)->map->name()->all());
        // The page of the booking shows them, and how many of how many are written.
        $this->clean($this->get(route('panel.hotel_stays.show', $in)))->assertSee('৩ জনের মধ্যে ৩ জন খাতায় লেখা')->assertSee('নমুনা শিশু তুলি')->assertSee('আইনজীবী যাচাই করছেন');
        $this->only(['service.hotel.booking.view']);
        $this->clean($this->get(route('panel.hotel_stays.show', $in)))->assertDontSee('নমুনা শিশু তুলি');
    }

    private function guestOf(HotelStay $stay): HotelGuest
    {
        return Guests::add($stay, $this->row(), $this->by);
    }

    private function sale(HotelStay $stay): string
    {
        $cost = DB::table('vouchers')->insertGetId(['id' => $id = (string) Str::uuid(), 'business_id' => $this->hotel->id, 'voucher_type' => 'sale', 'number' => 'T-1', 'voucher_date' => '2026-12-29', 'status' => 'posted', 'operation_id' => $stay->id, 'subtotal_paisa' => 100, 'total_paisa' => 100, 'created_by' => $this->by, 'created_at' => now(), 'updated_at' => now()], 'id');

        return (string) $cost;
    }
}
