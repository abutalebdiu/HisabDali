<?php

namespace App\Modules\EventBookings\Tests;

use App\Models\ScheduleOccurrence;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventBookings\Support\Calendar;
use App\Modules\EventBookings\Support\EventNews;
use App\Modules\EventBookings\Support\EventSettings;
use App\Modules\EventPackages\Support\Packages;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sales\Support\SalesException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M68.01 A hall is given once, a hold falls free, prices are copied, changes are remembered. Added by hand (batch 40). */
class EventBookingTest extends TestCase
{
    use EventSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEvents();
    }

    public function test_a_booking_with_its_operation_lines_and_day(): void
    {
        $booking = $this->booking(['extras' => [['name' => 'জেনারেটর', 'unit' => 'fixed', 'qty' => 2, 'rate_paisa' => 100000], ['name' => 'পান', 'unit' => 'per_guest', 'rate_paisa' => 1000]]]);

        $this->assertSame(EventBooking::BOOKED, $booking->state);
        $this->assertSame('active', $booking->operation->status);
        $this->assertStringStartsWith('EV-', $booking->code());
        // Rent 30,000 + 200 x 500 + 2 x 1,000 + 200 x 10.
        $this->assertSame([3000000, 10000000, 200000, 200000], $booking->lines->pluck('paisa')->all());
        $this->assertSame(13400000, $booking->total_paisa);
        $this->assertSame(['কাচ্চি বিরিয়ানি', 'বোরহানি'], $booking->lines[1]->contents);
        $this->assertSame(['2027-02-12'], DB::table('schedule_occurrences')->where('schedule_id', $booking->schedule_id)->pluck('due_on')->map(fn ($d) => substr($d, 0, 10))->all());
        $this->assertSame(0, $this->owed());
    }

    public function test_the_same_form_twice_is_one_booking(): void
    {
        $typed = $this->typed();
        $this->assertSame((string) Bookings::create($this->centre, $typed, $this->by)->id, (string) Bookings::create($this->centre, $typed, $this->by)->id);
        $this->assertSame(1, EventBooking::query()->count());
    }

    public function test_never_the_same_hall_day_and_clashing_shift_twice(): void
    {
        $first = $this->booking();
        $this->refused('event_bookings.taken', fn () => $this->booking());
        $this->refused('event_bookings.taken', fn () => $this->booking(['shift_id' => (string) $this->whole->id]));

        // Another shift, hall or day is free.
        $this->booking(['shift_id' => (string) $this->noon->id]);
        $this->booking(['hall_id' => (string) $this->upper->id]);
        $other = $this->booking(['event_on' => '2027-02-13']);
        $this->refused('event_bookings.taken', fn () => Bookings::change($other, ['event_on' => '2027-02-12', 'own_price' => true, 'sees' => true], $this->by));
        $this->assertSame('2027-02-13', $other->fresh()->event_on->toDateString());

        // The database keeps it too, whatever writes there.
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('event_bookings')->where('id', $other->id)->update(['event_on' => $first->event_on->toDateString()]);
    }

    public function test_two_at_once_wait_for_each_other(): void
    {
        // Every writer takes the lock of the business before it looks whether the hall is free.
        DB::enableQueryLog();
        $this->booking();
        $all = array_column(DB::getQueryLog(), 'query');
        $lock = collect($all)->search(fn ($q) => str_contains($q, 'pg_advisory_xact_lock(hashtext(?))'));
        $look = collect($all)->search(fn ($q) => str_contains($q, 'from "event_bookings"') && str_contains($q, '"hall_id" = ?'));
        $this->assertNotFalse($lock);
        $this->assertNotFalse($look);
        $this->assertLessThan($look, $lock);
    }

    public function test_a_hold_falls_free_by_itself(): void
    {
        $held = $this->booking(['hold' => true, 'held_until' => '2027-01-05']);
        $this->assertSame([EventBooking::HELD, 'planned'], [$held->state, $held->operation->status]);
        $this->refused('event_bookings.taken_held', fn () => $this->booking());

        // The day after it does not count any more, before any job has run.
        $this->clock('2027-01-06 09:00');
        $free = Calendar::free($this->centre, '2027-02-12', 200);
        $this->assertNull($free['halls'][0]['slots'][1]['booking']);
        $next = $this->booking();
        $this->assertSame(EventBooking::BOOKED, $next->state);
        $this->assertSame([EventBooking::CANCELLED, 'cancelled'], [$held->fresh()->state, $held->operation->fresh()->status]);

        $second = $this->booking(['event_on' => '2027-03-01', 'hold' => true, 'held_until' => '2027-01-08']);
        $this->assertSame(0, Bookings::releaseOver());
        $this->clock('2027-01-09 00:20');
        $this->assertSame(1, Bookings::releaseOver());
        $this->assertSame(EventBooking::CANCELLED, $second->fresh()->state);
        $this->assertSame(0, ScheduleOccurrence::query()->where('schedule_id', $second->fresh()->schedule_id)->count());
    }

    public function test_a_hold_that_is_over_is_booked_only_while_the_place_is_free(): void
    {
        $held = $this->booking(['hold' => true, 'held_until' => '2027-01-05']);
        $this->clock('2027-01-06 09:00');
        DB::table('event_bookings')->where('id', $held->id)->update(['held_until' => '2027-01-05']);
        $this->assertSame(EventBooking::BOOKED, Bookings::book($held->fresh(), $this->by)->state);
        $this->assertNull($held->fresh()->held_until);
    }

    public function test_more_guests_than_fit_need_a_yes(): void
    {
        $this->refused('event_bookings.fits', fn () => $this->booking(['guests' => 350]));
        $this->assertSame(350, $this->booking(['guests' => 350, 'fits' => true])->guests);
        $this->booking(['guests' => 900, 'hall_id' => (string) $this->upper->id]);
    }

    public function test_outside_as_many_as_the_business_says(): void
    {
        $out = ['hall_id' => null, 'place' => 'মাওনা, বড় মাঠ'];
        $first = $this->booking($out);
        $this->booking($out);
        $this->assertSame(2, Bookings::outside($this->centre, $this->night, '2027-02-12'));
        EventSettings::save($this->centre, ['outside_most' => 2]);
        $this->refused('event_bookings.outside_full', fn () => $this->booking($out));
        $this->booking(['shift_id' => (string) $this->noon->id] + $out);

        // The place is encrypted and in no audit line.
        $this->assertSame('মাওনা, বড় মাঠ', $first->fresh()->place);
        $this->assertStringNotContainsString('মাওনা', (string) DB::table('event_bookings')->where('id', $first->id)->value('place'));
        $this->assertStringNotContainsString('বড় মাঠ', DB::table('audit_logs')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_a_day_that_is_shut(): void
    {
        EventSettings::setShut($this->centre, '2027-02-12', 'মেরামত');
        $this->refused('event_bookings.shut', fn () => $this->booking());
        $this->assertSame('মেরামত', Calendar::free($this->centre, '2027-02-12')['shut']);
        EventSettings::setShut($this->centre, '2027-02-12', null);
        $this->booking();
    }

    public function test_prices_are_copied_and_follow_the_guests(): void
    {
        $booking = $this->booking();
        Packages::save($this->centre, $this->menu, ['kind' => 'menu', 'name' => 'কাচ্চি মেনু', 'price_by' => 'per_guest', 'price_paisa' => 90000, 'least_guests' => 100, 'note' => null, 'is_active' => true, 'items' => ['অন্য']], $this->by);
        $may = ['own_price' => true, 'sees' => true];

        $preview = Bookings::preview($booking, ['guests' => 250] + $may, $this->by);
        $this->assertSame([13000000, 15500000], [$preview['before']['total'], $preview['after']['total']]);
        $this->assertSame(200, $booking->fresh()->guests);

        $booking = Bookings::change($booking, ['guests' => 250, 'reason' => 'মেহমান বাড়ল'] + $may, $this->by);
        $this->assertSame(15500000, $booking->total_paisa);
        // At least 100 are charged, as it was agreed.
        $this->assertSame(3000000 + 5000000, Bookings::change($booking, ['guests' => 60] + $may, $this->by)->total_paisa);
        // Another shift brings the rent of that shift.
        $this->assertSame(2000000 + 5000000, Bookings::change($booking, ['shift_id' => (string) $this->noon->id] + $may, $this->by)->total_paisa);

        $changes = $booking->fresh()->changes;
        $this->assertCount(3, $changes);
        $this->assertEquals(['guests' => 200, 'charged' => 200, 'total' => 13000000], array_intersect_key($changes->last()->before, ['guests' => 1, 'charged' => 1, 'total' => 1]));
        $this->assertSame('মেহমান বাড়ল', $changes->last()->reason);
    }

    public function test_another_price_and_a_discount_only_by_who_may(): void
    {
        $this->refused('event_bookings.price_right', fn () => $this->booking(['own_price' => false, 'hall_rate_paisa' => 100]));
        $this->refused('event_bookings.price_right', fn () => $this->booking(['own_price' => false, 'packages' => [['package_id' => (string) $this->menu->id, 'rate_paisa' => 40000]]]));
        $this->assertSame(2500000 + 200 * 40000, $this->booking(['hall_rate_paisa' => 2500000, 'packages' => [['package_id' => (string) $this->menu->id, 'rate_paisa' => 40000]]])->total_paisa);

        // Who has no sums on the page writes none: the list counts, extras have no price yet.
        $blind = $this->booking(['event_on' => '2027-02-20', 'sees' => false, 'own_price' => false, 'hall_rate_paisa' => 1, 'extras' => [['name' => 'মাইক', 'unit' => 'fixed', 'qty' => 1, 'rate_paisa' => 5]], 'discount_type' => 'amount', 'discount_value' => '1000']);
        $this->assertSame([13000000, 0], [$blind->total_paisa, $blind->discount_paisa]);

        $this->assertSame(11700000, $this->booking(['event_on' => '2027-02-21', 'discount_type' => 'percent', 'discount_value' => '10'])->total_paisa);
        $this->refused('event_bookings.discount_over', fn () => $this->booking(['event_on' => '2027-02-22', 'discount_type' => 'amount', 'discount_value' => '9999999']));
        $this->centre->forceFill(['settings' => array_replace_recursive((array) $this->centre->fresh()->settings, ['sales' => ['discount_limits' => ['data_entry' => 5]]])])->save();
        $helper = $this->only(['service.events.booking.manage']);

        try {
            Bookings::create($this->centre, $this->typed(['event_on' => '2027-02-23', 'discount_type' => 'percent', 'discount_value' => '10']), (string) $helper->id);
            $this->fail('Discount over the limit of the person.');
        } catch (SalesException $e) {
            $this->assertStringContainsString('discount', $e->field);
        }
    }

    public function test_one_of_another_business_is_not_taken(): void
    {
        $this->refused('event_bookings.hall', fn () => $this->booking(['hall_id' => (string) Str::uuid()]));
        $this->refused('event_bookings.party_customer', fn () => $this->booking(['party_id' => (string) Str::uuid()]));
        $this->refused('event_bookings.package', fn () => $this->booking(['packages' => [['package_id' => (string) Str::uuid()]]]));
        $this->refused('event_bookings.day_far', fn () => $this->booking(['event_on' => '2036-01-01']));
        $this->refused('event_bookings.shift', fn () => $this->booking(['shift_id' => null]));
    }

    public function test_the_month_shows_whole_days_and_who_is_where(): void
    {
        $this->booking(['shift_id' => (string) $this->whole->id]);
        $this->booking(['hall_id' => null, 'place' => 'মাঠ']);
        $day = Calendar::month($this->centre, '2027-02')['days'][11];
        // The whole day takes the other shifts of that hall too.
        $this->assertNotNull($day['halls'][0]['slots'][0]['booking']);
        $this->assertNull($day['halls'][1]['slots'][0]['booking']);
        $this->assertCount(1, $day['outside']);
        $free = Calendar::free($this->centre, '2027-02-12', 500);
        $this->assertSame([false, true], array_column($free['halls'], 'fits'));
        $this->assertSame(3, $free['free']);

        DB::enableQueryLog();
        Calendar::month($this->centre, '2027-02');
        $few = count(DB::getQueryLog());

        foreach (range(14, 20) as $d) {
            $this->booking(['event_on' => "2027-02-$d"]);
        }

        DB::flushQueryLog();
        Calendar::month($this->centre, '2027-02');
        $this->assertLessThanOrEqual($few, count(DB::getQueryLog()));
    }

    public function test_the_morning_tells_numbers_and_no_names(): void
    {
        $this->booking(['event_on' => '2027-01-02']);
        $this->booking(['event_on' => '2027-01-02', 'shift_id' => (string) $this->noon->id]);
        $this->booking(['event_on' => '2027-01-04', 'hold' => true, 'held_until' => '2027-01-02']);
        $this->clock('2027-01-02 05:30');
        $this->assertSame(0, EventNews::run());
        $this->clock('2027-01-02 07:23');
        $this->assertSame(1, EventNews::run());
        $this->assertSame(0, EventNews::run());
        $said = Notification::query()->where('type', 'event.day')->where('channel', Notification::IN_APP)->firstOrFail();
        $this->assertStringContainsString('আজ ২ টি', $said->body);
        $this->assertStringContainsString('২ দিন পর ১ টি', $said->body);
        $this->assertStringNotContainsString('হাসান', $said->body.$said->title);
    }

    public function test_a_closed_account_forgets_the_words(): void
    {
        $booking = $this->booking(['hall_id' => null, 'place' => 'মাঠ', 'note' => 'ফোন দিন']);
        DB::table('businesses')->where('id', $this->centre->id)->update(['status' => 'closed']);
        Bookings::forget($this->by);
        $row = DB::table('event_bookings')->where('id', $booking->id)->first();
        $this->assertSame(['', null, null], [$row->title, $row->place, $row->note]);
        $this->assertSame(10000000, (int) $row->total_paisa);
    }

    public function test_without_hr_nobody_becomes_a_worker(): void
    {
        $this->booking(['party_id' => null, 'name' => 'নতুন গ্রাহক', 'mobile' => '+8801711555222']);
        $this->assertSame(['customer'], DB::table('party_roles')->distinct()->pluck('role_key')->all());
        $this->assertNotContains('M68', (array) config('hisabdali.parties.role_modules.worker'));
    }
}
