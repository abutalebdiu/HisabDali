<?php

namespace App\Modules\HotelGuests\Tests;

use App\Models\AuditLog;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Support\FormNews;
use App\Modules\HotelGuests\Support\GuestPapers;
use App\Modules\HotelGuests\Support\Guests;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M69.03 The guest book: who was here, print and Excel, form D of foreign guests, and what happens to what was written. Added by hand (batch 41). */
class HotelGuestBookTest extends TestCase
{
    use GuestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGuests();
    }

    /** @return list<string> */
    private function names(string $from, string $to): array
    {
        return Guests::here($this->hotel, $from, $to)->map->name()->all();
    }

    public function test_who_was_here_on_which_day(): void
    {
        $stay = $this->came();
        $this->assertSame([['করিম সাহেব', 'সালমা বেগম'], []], [$this->names('2026-12-29', '2026-12-29'), $this->names('2026-12-28', '2026-12-28')]);
        $this->clock('2026-12-30 08:00');
        Guests::left($this->guest('সালমা বেগম'));
        $this->clock('2026-12-31 10:00');
        Stays::checkOut($stay, '2026-12-31', $this->by);
        // The day of leaving counts; after it nobody is here.
        $this->assertSame(['করিম সাহেব', 'সালমা বেগম'], $this->names('2026-12-30', '2026-12-31'));
        $this->assertSame(['করিম সাহেব'], $this->names('2026-12-31', '2026-12-31'));
        $this->assertSame([], $this->names('2027-01-01', '2027-01-01'));
        // Booked and not here yet: not in the book.
        $later = $this->stay(['arrive_on' => '2027-01-02', 'leave_on' => '2027-01-03']);
        Guests::add($later, $this->row(['name' => 'আবুল হাসান']), $this->by);
        $this->assertSame([], $this->names('2027-01-02', '2027-01-02'));
        // Another hotel sees nobody.
        $this->signInOwner('hotel');
        $this->clean($this->get(route('panel.hotel_guests.index', ['period' => 'custom', 'from' => '2026-12-29', 'to' => '2026-12-30'])))->assertDontSee('করিম সাহেব');
    }

    public function test_the_page_searches_names_without_an_address(): void
    {
        $this->clean($this->get(route('panel.hotel_guests.index')))->assertSee('কোনো অতিথি নেই');
        $this->came();
        $url = route('panel.hotel_guests.index');
        $this->clean($this->get($url))->assertSee('সালমা বেগম')->assertSee('রুম ১০১')->assertSee('রাজশাহী থেকে')->assertSee('এখন আছেন')->assertDontSee('৩,০০০');
        $this->clean($this->post($url, ['q' => 'সালমা']))->assertSee('সালমা বেগম')->assertDontSee('>করিম সাহেব', false)->assertSee('১ জন');
        $this->clean($this->post($url, ['q' => 'রহিম']))->assertSee('এই নামে কাউকে পাওয়া যায়নি');
        // A name in the address is not read.
        $this->clean($this->get($url.'?q=রহিম'))->assertSee('সালমা বেগম');
        $this->clock('2027-06-01 10:00');
        $this->clean($this->get(route('panel.hotel_guests.index', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2027-05-31'])))->assertSee('সর্বোচ্চ ৯২ দিনের')->assertDontSee('সালমা বেগম');
    }

    public function test_print_and_excel_are_written_down_and_have_numbers_only_with_the_key_and_the_gate(): void
    {
        $this->came();
        $gate = $this->openGate();
        $guest = $this->guest('করিম সাহেব');
        GuestPapers::save($this->hotel, $guest, ['kind' => 'passport', 'number' => 'A01234567'], [], [], $this->by);
        $go = fn (array $with) => $this->get(route('panel.hotel_guests.index', $with));

        $print = $this->clean($go(['export' => 'print']));
        $print->assertSee('সালমা বেগম')->assertDontSee('A01234567')->assertDontSee('A০১২৩৪৫৬৭');
        $this->assertStringContainsString('no-store', (string) $print->headers->get('Cache-Control'));
        $csv = (string) $go(['export' => 'csv'])->assertOk()->getContent();
        $this->assertStringContainsString('সালমা বেগম', $csv);
        $this->assertStringNotContainsString('A01234567', $csv);
        $go(['export' => 'xlsx'])->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertSame(0, AuditLog::query()->where('event', 'service.hotel.guest.papers_listed')->count());

        $this->assertStringContainsString('A01234567', (string) $go(['export' => 'csv', 'numbers' => '1'])->getContent());
        $go(['export' => 'print', 'numbers' => '1'])->assertOk();
        $this->assertSame([2, 2, 3], [AuditLog::query()->where('event', 'service.hotel.guest.papers_listed')->count(), AuditLog::query()->where('event', 'service.hotel.guests.printed')->count(), AuditLog::query()->where('event', 'service.hotel.guests.exported')->count()]);
        $this->assertDoesNotMatchRegularExpression('/A01234567|সালমা|করিম/u', (string) json_encode(AuditLog::query()->where('event', 'like', 'service.hotel.guest%')->get()->map(fn ($a) => $a->getAttributes()), JSON_UNESCAPED_UNICODE));
        // The page itself never shows a number, only that there is a paper.
        $this->clean($go(['numbers' => '1']))->assertDontSee('A01234567')->assertDontSee('4567')->assertSee('কাগজ রাখা আছে');

        // Shut again: no numbers for anybody.
        $gate->forceFill(['shut_at' => now(), 'shut_reason' => 'বন্ধ'])->save();
        $this->assertStringNotContainsString('A01234567', (string) $go(['export' => 'csv', 'numbers' => '1'])->getContent());
        $gate->forceFill(['shut_at' => null, 'shut_reason' => null])->save();

        // The desk prints at night without the right to export, and without numbers.
        $this->only(['service.hotel.guest.view']);
        $this->clean($go(['export' => 'print', 'numbers' => '1']))->assertSee('সালমা বেগম')->assertDontSee('01234567');
        $go(['export' => 'csv'])->assertForbidden();
    }

    public function test_one_guest_is_added_changed_leaves_earlier_and_is_deleted(): void
    {
        $stay = $this->came(['adults' => 3]);
        $this->clean($this->get(route('panel.hotel_guests.create', $stay)))->assertDontSee('name="number"', false)->assertDontSee('type="file"', false);
        $this->post(route('panel.hotel_guests.store', $stay), $this->row(['name' => 'রিমা', 'age_group' => 'child', 'number' => self::NID]))->assertSessionHasErrors('form');
        $this->post(route('panel.hotel_guests.store', $stay), $this->row(['name' => 'রিমা', 'age_group' => 'child', 'relation' => 'মেয়ে']))->assertSessionHasNoErrors();
        $rima = $this->guest('রিমা');
        $this->assertSame(['child', false, true], [$rima->age_group, $rima->is_first, $rima->in_at !== null]);
        $this->clean($this->get(route('panel.hotel_guests.edit', $rima)))->assertSee('value="রিমা"', false);
        $this->put(route('panel.hotel_guests.update', $rima), $this->row(['name' => 'রিমা আক্তার', 'nationality' => 'other', 'country' => 'নেপাল']))->assertSessionHasNoErrors();
        $this->assertSame([true, 'নেপাল'], [$this->guest('রিমা আক্তার')->foreign, $this->guest('রিমা আক্তার')->words()['country']]);

        $this->post(route('panel.hotel_guests.left', $rima))->assertSessionHasNoErrors();
        $this->assertNotNull($rima->fresh()->out_at);
        $this->post(route('panel.hotel_guests.left', $rima), ['here' => '1']);
        $this->assertNull($rima->fresh()->out_at);
        // The last one leaves with the check-out.
        Guests::left($rima);
        Guests::left($this->guest('সালমা বেগম'));
        $this->not('last', fn () => Guests::left($this->guest('করিম সাহেব')));

        $this->not('is_first', fn () => Guests::remove($this->guest('করিম সাহেব')));
        $this->delete(route('panel.hotel_guests.destroy', $rima))->assertSessionHasNoErrors();
        $this->assertSame(2, HotelGuest::query()->count());
        Stays::checkOut($stay, '2026-12-29', $this->by);
        $this->not('gone', fn () => Guests::remove($this->guest('সালমা বেগম')));
        // One who was forgotten is written afterwards, with the time of the check-in.
        $late = Guests::add($stay->fresh(), $this->row(['name' => 'জরিনা']), $this->by);
        $this->assertSame('29-12-2026 11:00', $late->in_at->setTimezone('Asia/Dhaka')->format('d-m-Y H:i'));
        // A word is still put right after they left.
        $this->put(route('panel.hotel_guests.update', $this->guest('সালমা বেগম')), $this->row(['name' => 'সালমা খাতুন']))->assertSessionHasNoErrors();
        $this->assertDoesNotMatchRegularExpression('/রিমা|সালমা|নেপাল|মেয়ে|জরিনা/u', $this->everything());
    }

    public function test_form_d_of_a_foreign_guest_is_pointed_out_once_and_never_by_name(): void
    {
        $stay = Guests::checkIn($this->stay(), ['adults' => 2, 'children' => 0, 'guests' => [$this->row(['nationality' => 'other', 'country' => 'নেপাল', 'seen_kind' => 'passport']), $this->row(['name' => 'সালমা বেগম'])]], $this->by);
        $guest = $this->guest('করিম সাহেব');
        $this->not('not_foreign', fn () => Guests::formD($this->guest('সালমা বেগম'), '2026-12-29', $this->by));
        $this->clean($this->get(route('panel.hotel_desk.index')))->assertSee('ফর্ম D বাকি: ১');
        $this->assertSame(0, FormNews::run());
        $this->clock('2026-12-30 05:10');
        $this->assertSame(1, FormNews::run());
        $this->assertSame(0, FormNews::run());
        $said = Notification::query()->where('type', 'hotel.form_d')->where('channel', Notification::IN_APP)->firstOrFail();
        $this->assertStringContainsString('১ জন বিদেশি অতিথি ১৮ ঘণ্টার', $said->body);
        $this->assertDoesNotMatchRegularExpression('/করিম|নেপাল|১০১/u', (string) json_encode($said->getAttributes(), JSON_UNESCAPED_UNICODE));

        $this->post(route('panel.hotel_guests.form_d', $guest), ['form_d_on' => '2026-12-28'])->assertSessionHasErrors('form_d_on');
        $this->post(route('panel.hotel_guests.form_d', $guest), ['form_d_on' => '2026-12-31'])->assertSessionHasErrors('form_d_on');
        $this->post(route('panel.hotel_guests.form_d', $guest), ['form_d_on' => '2026-12-30'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-30', $guest->fresh()->form_d_on->toDateString());
        $this->post(route('panel.hotel_guests.form_d', $guest), ['undo' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($guest->fresh()->form_d_on);

        // Marked in time: nobody is told.
        $other = Guests::add($stay->fresh(), $this->row(['name' => 'রাম', 'nationality' => 'other', 'country' => 'নেপাল']), $this->by);
        Guests::formD($other, '2026-12-30', $this->by);
        $this->clock('2026-12-31 05:00');
        $this->assertSame(0, FormNews::run());
    }

    public function test_guests_of_a_stay_that_is_called_off_go(): void
    {
        $stay = $this->stay();
        Guests::add($stay, $this->row(['name' => 'আবুল হাসান']), $this->by);
        $came = $this->came(['rooms' => [$this->room('102')]]);
        Stays::cancel($stay, HotelStay::CANCELLED, 'আসবেন না', $this->by);
        $this->not('state', fn () => Guests::add($stay->fresh(), $this->row(), $this->by));
        // The nightly job finds what is left, whoever called it off.
        GuestPapers::purge();
        $this->assertSame([0, 2], [DB::table('hotel_guests')->where('stay_id', $stay->id)->count(), DB::table('hotel_guests')->where('stay_id', $came->id)->count()]);
    }

    public function test_every_page_in_english(): void
    {
        DB::table('parties')->where('id', $this->karim->id)->update(['name' => 'Karim Mia']);
        DB::table('hotel_room_types')->where('business_id', $this->hotel->id)->update(['name' => 'Double']);
        $this->karim->refresh();
        $row = ['name' => 'Karim Mia', 'from' => 'Rajshahi', 'to' => 'Teknaf', 'nationality' => 'other', 'country' => 'Nepal'];
        $stay = $this->stay(['rooms' => [$this->room('101'), $this->room('102')]]);
        $this->english(route('panel.hotel_desk.index'));
        $this->english(route('panel.hotel_desk.form', $stay));
        $this->english(route('panel.hotel_guests.create', $stay));
        Guests::checkIn($stay, ['adults' => 2, 'children' => 0, 'guests' => [$this->row($row), $this->row(['relation' => 'Wife', 'name' => 'Salma'] + $row)]], $this->by);
        $this->english(route('panel.hotel_desk.index'));
        $this->english(route('panel.hotel_guests.index'));
        $this->english(route('panel.hotel_guests.edit', $this->guest('Salma')));
        $this->withSession(['locale' => 'en'])->get(route('panel.hotel_guests.index', ['export' => 'print']))->assertOk()->assertSee('Salma')->assertSee('Coming from');
        $this->app->setLocale('en');
        $html = $this->clean($this->partial('stay', ['stay' => $stay->fresh()]));
        $this->assertDoesNotMatchRegularExpression('/[ক-হ]/u', strip_tags((string) $html->getContent()));
    }

    /** The partial that the page of a booking takes in. @param array<string, mixed> $data */
    private function partial(string $name, array $data): TestResponse
    {
        return TestResponse::fromBaseResponse(response(view('hotel_guests::partials.'.$name, $data + ['errors' => new ViewErrorBag])->render()));
    }
}
