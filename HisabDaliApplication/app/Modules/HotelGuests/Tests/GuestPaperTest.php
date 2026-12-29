<?php

namespace App\Modules\HotelGuests\Tests;

use App\Models\AuditLog;
use App\Modules\Home\Tests\Ids;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Models\HotelGuestPaper;
use App\Modules\HotelGuests\Models\HotelPaperGate;
use App\Modules\HotelGuests\Support\GuestPapers;
use App\Modules\HotelGuests\Support\Guests;
use App\Modules\HotelStays\Support\Stays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M69.03 Identity papers: locked by the plan, encrypted when they are open, seen only with a key of their own, gone on their day. Added by hand (batch 41). */
class GuestPaperTest extends TestCase
{
    use GuestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGuests();
    }

    /** @return list<string> */
    private function files(): array
    {
        return Storage::disk('local')->allFiles();
    }

    private function paper(string $name = 'করিম সাহেব'): HotelGuest
    {
        $guest = $this->guest($name);
        GuestPapers::save($this->hotel, $guest, ['kind' => 'nid', 'number' => self::NID], ['front' => $this->picture(), 'back' => $this->picture('b.png')], [], $this->by);

        return $guest->fresh();
    }

    public function test_nothing_is_taken_while_the_gate_is_shut(): void
    {
        $this->came();
        $guest = $this->guest('করিম সাহেব');
        $this->get(route('panel.hotel_guests.paper', $guest))->assertRedirect()->assertSessionHas('error', __('hotel_papers.closed'));
        $this->put(route('panel.hotel_guests.paper.update', $guest), ['kind' => 'nid', 'number' => self::NID, 'front' => $this->picture()])->assertSessionHas('error', __('hotel_papers.errors.shut'));
        $this->not('shut', fn () => GuestPapers::save($this->hotel, $guest, ['kind' => 'nid', 'number' => self::NID], [], [], $this->by));
        $this->assertSame([0, []], [HotelGuestPaper::query()->count(), $this->files()]);
        $this->assertStringNotContainsString(self::NID, $this->everything().json_encode(session()->all()));
    }

    public function test_number_and_pictures_are_encrypted_and_every_look_is_written_down(): void
    {
        $this->came();
        $this->openGate();
        $guest = $this->guest('করিম সাহেব');
        $this->clean($this->get(route('panel.hotel_guests.paper', $guest)))->assertSee('name="number"', false)->assertSee('name="front"', false);
        // Bangla digits, with a gap.
        $this->put(route('panel.hotel_guests.paper.update', $guest), ['kind' => 'nid', 'number' => '১২৩৪ ৫০৯৮৭৬', 'front' => $this->picture()])->assertSessionHasNoErrors()->assertRedirect(route('panel.hotel_stays.show', $guest->stay_id));
        $paper = HotelGuestPaper::query()->sole();
        $this->assertSame([self::NID, '9876', 30], [$paper->number, $paper->number_last4, $paper->keep_days]);
        $this->assertStringNotContainsString(self::NID, $this->everything());
        $this->assertCount(1, $this->files());
        $raw = (string) Storage::disk('local')->get($this->files()[0]);
        $this->assertStringStartsWith('k:', $raw);
        $this->assertFalse(@imagecreatefromstring($raw));

        // The page shows the last four; the whole number after a press that is written down.
        $this->clean($this->get(route('panel.hotel_guests.paper', $guest)))->assertDontSee(self::NID)->assertSee('9876');
        $this->assertSame(0, AuditLog::query()->where('event', 'service.hotel.guest.paper_seen')->count());
        $page = $this->clean($this->post(route('panel.hotel_guests.paper.number', $guest)));
        $page->assertSee(self::NID)->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $picture = $this->get(route('panel.hotel_guests.paper.picture', [$guest, 'front']))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertNotFalse(@imagecreatefromstring((string) $picture->getContent()));
        $this->get(route('panel.hotel_guests.paper.picture', [$guest, 'back']))->assertNotFound();
        $seen = AuditLog::query()->where('event', 'service.hotel.guest.paper_seen')->get();
        $this->assertCount(2, $seen);
        // Never the number, its last four or whose it is.
        $this->assertDoesNotMatchRegularExpression('/'.self::NID.'|9876|করিম/u', Ids::without(json_encode(AuditLog::query()->where('event', 'like', 'service.hotel.guest.%')->get()->map(fn ($a) => Arr::except($a->getAttributes(), ['id', 'created_at', 'request_id'])), JSON_UNESCAPED_UNICODE)));
    }

    public function test_a_wrong_number_never_comes_back(): void
    {
        $this->came();
        $this->openGate(['pictures' => false]);
        $guest = $this->guest('করিম সাহেব');
        $page = route('panel.hotel_guests.paper', $guest);
        $put = fn (array $with) => $this->from($page)->put(route('panel.hotel_guests.paper.update', $guest), $with + ['kind' => 'nid']);
        $put(['number' => '12345098761'])->assertSessionHasErrors(['number' => __('hotel_papers.errors.nid')]);
        $this->assertStringNotContainsString('12345098761', (string) json_encode(session()->all()));
        $put(['number' => 'AB1', 'kind' => 'passport'])->assertSessionHasErrors('number');
        $put(['number' => ''])->assertSessionHasErrors('number');
        $put(['kind' => 'something', 'number' => self::NID])->assertSessionHasErrors('kind');
        // Pictures are not in the opinion.
        $this->clean($this->get($page))->assertDontSee('type="file"', false);
        $put(['number' => self::NID, 'front' => $this->picture()])->assertSessionHas('error', __('hotel_papers.errors.no_pictures'));
        $this->assertSame([0, []], [HotelGuestPaper::query()->count(), $this->files()]);

        $put(['kind' => 'passport', 'number' => 'a 0123-4567', 'valid_until' => '2030-01-31', 'visa' => 'পর্যটক'])->assertSessionHasNoErrors();
        $paper = HotelGuestPaper::query()->sole();
        $this->assertSame(['A01234567', '2030-01-31'], [$paper->number, $paper->words()['valid_until']]);
        $this->assertStringNotContainsString('পর্যটক', $this->everything());
        // Another kind of paper needs its own number; the same kind keeps it.
        $put(['kind' => 'licence', 'number' => ''])->assertSessionHasErrors('number');
        $put(['kind' => 'passport', 'number' => '', 'valid_until' => '2031-01-31'])->assertSessionHasNoErrors();
        $this->assertSame('A01234567', $paper->fresh()->number);
    }

    public function test_who_checks_in_writes_a_paper_and_cannot_read_it(): void
    {
        $this->came();
        $this->openGate();
        $guest = $this->paper();
        $this->only(['service.hotel.guest.view', 'service.hotel.guest.manage', 'service.hotel.booking.view']);
        $page = $this->clean($this->get(route('panel.hotel_guests.paper', $guest)));
        $page->assertDontSee('9876')->assertDontSee(route('panel.hotel_guests.paper.picture', [$guest, 'front']))->assertSee('দেখার অনুমতি আপনার নেই');
        $this->post(route('panel.hotel_guests.paper.number', $guest))->assertForbidden();
        $this->get(route('panel.hotel_guests.paper.picture', [$guest, 'front']))->assertForbidden();
        $this->delete(route('panel.hotel_guests.paper.clear', $guest), ['yes' => '1'])->assertForbidden();
        $this->put(route('panel.hotel_guests.paper.update', $guest), ['kind' => 'nid', 'number' => '9876501234'])->assertSessionHasNoErrors();
        $this->assertSame('9876501234', $guest->paper()->first()->number);
        // The other way round: may look, and writes nothing.
        $this->only(['service.hotel.guest.view', 'service.hotel.guest.paper', 'service.hotel.booking.view']);
        $this->clean($this->get(route('panel.hotel_guests.paper', $guest)))->assertSee('1234')->assertDontSee('name="number"', false);
        $this->put(route('panel.hotel_guests.paper.update', $guest), ['kind' => 'nid', 'number' => self::NID])->assertForbidden();
    }

    /** Another kind of paper takes the place of the whole one before; and who may not see what is kept does not wipe it by leaving a box empty. */
    public function test_nothing_of_the_paper_before_stays_and_nothing_unseen_is_wiped(): void
    {
        $this->came();
        $this->openGate();
        $guest = $this->guest('করিম সাহেব');
        $put = fn (array $data) => $this->put(route('panel.hotel_guests.paper.update', $guest), $data)->assertSessionHasNoErrors();
        $put(['kind' => 'passport', 'number' => 'A01234567', 'valid_until' => '2031-01-31', 'visa' => 'T', 'front' => $this->picture()]);
        $this->only(['service.hotel.guest.view', 'service.hotel.guest.manage', 'service.hotel.booking.view']);
        $put(['kind' => 'passport', 'number' => '', 'valid_until' => '', 'visa' => '', 'back' => $this->picture('back.jpg')]);
        $paper = HotelGuestPaper::query()->sole();
        $this->assertSame(['valid_until' => '2031-01-31', 'visa' => 'T'], $paper->words());
        $this->assertCount(2, $this->files());

        $put(['kind' => 'nid', 'number' => self::NID, 'valid_until' => '', 'visa' => '']);
        $paper->refresh();
        $this->assertSame([self::NID, null, null, ['valid_until' => null, 'visa' => null]], [$paper->number, $paper->front_path, $paper->back_path, $paper->words()]);
        $this->assertCount(0, $this->files());
    }

    public function test_a_paper_goes_on_its_day_also_while_the_gate_is_shut(): void
    {
        $stay = $this->came();
        $gate = $this->openGate();
        $this->paper();
        $this->paper('সালমা বেগম');
        $this->assertCount(4, $this->files());
        // In the house: nothing goes, however long.
        $this->assertSame(0, GuestPapers::purge('2030-01-01'));
        $this->clock('2026-12-30 09:00');
        Guests::left($this->guest('সালমা বেগম'));
        $this->clock('2026-12-31 10:00');
        Stays::checkOut($stay, '2026-12-31', $this->by);
        $gate->forceFill(['shut_at' => now(), 'shut_reason' => 'বন্ধ'])->save();
        $this->get(route('panel.hotel_guests.paper', $this->guest('করিম সাহেব')))->assertSessionHas('error');

        $this->assertSame('2027-01-29', GuestPapers::deleteOn($this->guest('সালমা বেগম')->paper));
        $this->assertSame(0, GuestPapers::purge('2027-01-28'));
        $this->assertSame(1, GuestPapers::purge('2027-01-29'));
        $this->assertCount(2, $this->files());
        $this->assertSame(1, GuestPapers::purge('2027-01-30'));
        $this->assertSame([[], 0, 2], [$this->files(), HotelGuestPaper::query()->count(), HotelGuest::query()->count()]);
        $this->assertSame(2, AuditLog::query()->where('event', 'service.hotel.guest.paper_removed')->count());
        $this->assertStringContainsString('hotel-guest-papers', (string) file_get_contents(base_path('routes/console.php')));
    }

    public function test_a_shorter_time_said_later_counts_for_papers_before(): void
    {
        $stay = $this->came();
        $this->openGate();
        $guest = $this->paper();
        $this->clock('2026-12-31 10:00');
        Stays::checkOut($stay, '2026-12-31', $this->by);
        HotelPaperGate::query()->update(['shut_at' => now(), 'shut_reason' => 'নতুন মত']);
        $this->openGate(['keep_days' => 5]);
        $this->assertSame('2027-01-05', GuestPapers::deleteOn($guest->fresh()->paper));
        $this->clock('2027-01-01 10:00');
        HotelPaperGate::query()->notShut()->update(['shut_at' => now(), 'shut_reason' => 'নতুন মত']);
        // A longer one does not.
        $this->openGate(['keep_days' => 90]);
        $this->assertSame('2027-01-30', GuestPapers::deleteOn($guest->fresh()->paper));
    }

    public function test_a_paper_is_deleted_by_hand_with_a_tick_and_with_the_check_in_that_was_a_mistake(): void
    {
        $stay = $this->came();
        $gate = $this->openGate();
        $guest = $this->paper();
        $this->delete(route('panel.hotel_guests.paper.clear', $guest))->assertSessionHas('error', __('hotel_papers.errors.yes'));
        $this->assertCount(2, $this->files());
        // Also while the gate is shut.
        $gate->forceFill(['shut_at' => now(), 'shut_reason' => 'বন্ধ'])->save();
        $this->delete(route('panel.hotel_guests.paper.clear', $guest), ['yes' => '1'])->assertSessionHas('success');
        $this->assertSame([[], 2], [$this->files(), HotelGuest::query()->count()]);

        $this->openGate();
        $this->paper();
        Guests::undoCheckIn($stay, $this->by);
        $this->assertSame([[], 0], [$this->files(), HotelGuestPaper::query()->count()]);
        // Nobody is here: no paper is taken.
        $this->not('not_here', fn () => $this->paper());
        $this->assertSame([], $this->files());
    }

    public function test_the_owner_deletes_the_account_and_the_files_go(): void
    {
        $this->came();
        $this->openGate();
        $this->paper();
        Guests::forget($this->by);
        $this->assertSame(2, HotelGuest::query()->count());
        DB::table('businesses')->where('id', $this->hotel->id)->update(['status' => 'closed']);
        Guests::forget($this->by);
        $this->assertSame([0, 0, []], [DB::table('hotel_guests')->count(), DB::table('hotel_guest_papers')->count(), $this->files()]);
        $this->assertStringContainsString('HotelGuests\Support\Guests::forget', (string) file_get_contents(app_path('Modules/AccountSecurity/Support/AccountDeletion.php')));
    }

    public function test_the_page_in_english(): void
    {
        DB::table('parties')->where('id', $this->karim->id)->update(['name' => 'Karim Mia']);
        $this->karim->refresh();
        $stay = $this->stay();
        Guests::checkIn($stay, ['adults' => 2, 'children' => 0, 'guests' => [$this->row(['name' => 'Karim Mia', 'from' => 'Rajshahi', 'to' => 'Teknaf', 'nationality' => 'other', 'country' => 'Nepal'])]], $this->by);
        $this->openGate();
        $this->english(route('panel.hotel_guests.paper', $guest = $this->guest('Karim Mia')));
        $this->paper('Karim Mia');
        $this->english(route('panel.hotel_guests.paper', $guest));
        $this->only(['service.hotel.guest.view', 'service.hotel.guest.manage']);
        $this->english(route('panel.hotel_guests.paper', $guest));
    }
}
