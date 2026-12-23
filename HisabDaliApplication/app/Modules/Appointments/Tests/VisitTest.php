<?php

namespace App\Modules\Appointments\Tests;

use App\Models\AuditLog;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentLine;
use App\Modules\Appointments\Support\DayBoard;
use App\Modules\Appointments\Support\DayPlan;
use App\Modules\Appointments\Support\Visits;
use App\Modules\Appointments\Support\VisitWords;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M42.02 Bookings, the queue and the steps of a visit. Added by hand (batch 26). */
class VisitTest extends TestCase
{
    use RefreshDatabase, VisitTestSetup;

    public function test_a_booking_holds_the_time_of_the_person_and_is_written_once(): void
    {
        $data = $this->booking('15:00', ['lines' => [$this->line($this->haircut, $this->shirin), $this->line($this->facial, $this->mitu)]]);
        $visit = Visits::book($this->salon, $data, (string) $this->salonOwner->getKey())['visit'];
        $again = Visits::book($this->salon, $data, (string) $this->salonOwner->getKey())['visit'];

        $this->assertTrue($again->is($visit));
        $this->assertSame(1, Appointment::query()->count());
        $this->assertSame(['15:00-15:20 শিরিন আক্তার', '15:20-16:20 মিতু রানী'], $this->linesOf($visit));
        $this->assertSame(['planned', 'সালমা আক্তার', '+8801711223344', null], [$this->stateOf($visit), $visit->customer_name, $visit->mobile, $visit->serial]);
        $this->assertStringStartsWith('AT-26-', $visit->code());
        $this->assertSame((string) $visit->operation_id, (string) $visit->id);
        $this->assertSame([['service_id' => (string) $this->haircut->id, 'staff_id' => (string) $this->shirin->id, 'price_paisa' => 20000], ['service_id' => (string) $this->facial->id, 'staff_id' => (string) $this->mitu->id, 'price_paisa' => 100000]],
            array_map(fn (array $l) => array_diff_key($l, ['line_id' => 0]), Visits::toBill($visit)));
        $this->assertSame(1, AuditLog::query()->where('event', 'service.salon.appointment.created')->count());
    }

    public function test_nobody_is_promised_twice(): void
    {
        $this->book('15:00');
        $e = $this->assertRefused('taken', fn () => $this->book('15:10'));
        $this->assertStringContainsString('১৪:৩০', $e->userMessage());
        $this->assertStringContainsString('শিরিন', $e->userMessage());
        // Right after it, and with somebody else, it fits.
        $this->book('15:20');
        $this->assertSame(['15:10-15:30 মিতু রানী'], $this->linesOf($this->book('15:10', ['lines' => [$this->line($this->haircut)]])));
        $this->assertRefused('taken_all', fn () => $this->book('15:10', ['lines' => [$this->line($this->haircut)]]));
        $this->assertSame(3, Appointment::query()->count());

        // Whatever the program does, the database keeps two promised times of one person apart.
        $line = AppointmentLine::query()->where('staff_id', $this->shirin->id)->firstOrFail();
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $line->replicate()->forceFill(['starts_at' => $line->starts_at->addMinutes(5), 'ends_at' => $line->ends_at->addMinutes(5)])->save());
    }

    public function test_as_many_people_as_chairs(): void
    {
        SalonSettings::save($this->salon, ['chairs' => 1]);
        $this->book('15:00');
        $this->assertRefused('chairs', fn () => $this->book('15:00', ['lines' => [$this->line($this->haircut, $this->mitu)]]));
        $this->book('15:20', ['lines' => [$this->line($this->haircut, $this->mitu)]]);
        $this->assertNotContains('15:00', $this->starts());
        $this->assertContains('15:45', $this->starts());
    }

    public function test_free_times_are_in_steps_in_the_hours_of_work_and_from_now_on(): void
    {
        $this->clockAt('2026-12-22 12:07');
        $this->book('12:30');
        $this->assertSame(['13:00', '13:15'], array_slice($this->starts(), 0, 2));
        $this->assertSame('19:30', collect($this->starts())->last());
        $this->assertSame('10:00', $this->starts('2026-12-23')[0]);

        Staff::dayOff($this->shirin, '2026-12-23', '2026-12-23', (string) $this->salonOwner->getKey());
        $this->assertSame([], $this->starts('2026-12-23'));
        $e = $this->assertRefused('not_working', fn () => $this->book('11:00', [], '2026-12-23'));
        $this->assertSame('time', $e->field);
        $this->assertRefused('not_working', fn () => $this->book('08:00', [], '2026-12-24'));
        // A bride at six in the morning, on purpose.
        $early = $this->book('06:00', ['outside' => true, 'lines' => [$this->line($this->bridal, $this->shirin)]], '2026-12-24');
        $this->assertTrue($early->outside);
        $this->assertRefused('taken', fn () => $this->book('08:00', ['outside' => true], '2026-12-24'));
    }

    public function test_days_services_and_staff_are_checked(): void
    {
        $this->assertRefused('past', fn () => $this->book('11:00', [], '2026-12-21'));
        $this->assertRefused('time_over', fn () => $this->book('03:00', ['outside' => true]));
        $this->assertRefused('far', fn () => $this->book('11:00', [], '2027-01-22'));
        $this->assertRefused('no_service', fn () => $this->book('15:00', ['lines' => []]));
        $this->assertRefused('too_many', fn () => $this->book('15:00', ['lines' => array_fill(0, 9, $this->line($this->haircut))]));
        $this->assertRefused('service', fn () => $this->book('15:00', ['lines' => [['service_id' => (string) Str::uuid(), 'staff_id' => null]]]));
        $this->assertRefused('staff', fn () => $this->book('15:00', ['lines' => [['service_id' => (string) $this->haircut->id, 'staff_id' => (string) Str::uuid()]]]));
        $this->assertRefused('form', fn () => $this->book('15:00', ['key' => 'x']));

        $only = $this->staffMember('নাপিত করিম', null, ['all_services' => false, 'services' => [(string) $this->haircut->id]]);
        $this->assertRefused('cannot', fn () => $this->book('15:00', ['lines' => [$this->line($this->facial, $only)]]));
        $this->book('15:00', ['lines' => [$this->line($this->haircut, $only)]]);

        foreach ([$this->shirin, $this->mitu] as $one) {
            Staff::setActive($one, false);
        }

        $this->assertRefused('nobody_does', fn () => $this->book('16:00', ['lines' => [$this->line($this->facial)]]));
        $this->assertSame(1, Appointment::query()->count());
    }

    public function test_the_customer_is_found_by_mobile_or_made(): void
    {
        $new = $this->book('15:00', ['party_id' => null, 'name' => 'রিনা খাতুন', 'mobile' => '+8801911000001']);
        $party = Party::query()->where('mobile', '+8801911000001')->sole();
        $this->assertSame([(string) $party->id, 'customer'], [(string) $new->party_id, $party->roles()->value('role_key')]);

        $e = $this->assertRefused('same_person', fn () => $this->book('16:00', ['party_id' => null, 'name' => 'বীণা', 'mobile' => '+8801911000001']));
        $this->assertStringContainsString('রিনা খাতুন', $e->userMessage());
        $same = $this->book('16:00', ['party_id' => null, 'name' => 'বীণা', 'mobile' => '+8801911000001', 'same_person' => true]);
        $this->assertSame([(string) $party->id, 'রিনা খাতুন'], [(string) $same->party_id, $same->customer_name]);
        // The mobile alone is enough for somebody who is known.
        $this->assertSame((string) $party->id, (string) $this->book('17:00', ['party_id' => null, 'mobile' => '+8801911000001'])->party_id);
        $this->assertRefused('customer', fn () => $this->book('18:00', ['party_id' => null, 'name' => 'নাম আছে']));
        $this->assertRefused('name', fn () => $this->book('18:00', ['party_id' => null, 'mobile' => '+8801911000002']));

        // A customer of another business is not one of this one.
        $this->assertRefused('customer', fn () => $this->book('18:00', ['party_id' => (string) Str::uuid()]));
        $this->assertSame([(string) $same->id, (string) $new->id], array_values(array_intersect(Visits::of($this->salon, (string) $party->id)->modelKeys(), [(string) $new->id, (string) $same->id])));
    }

    public function test_every_few_weeks_leaves_out_a_day_that_is_not_free(): void
    {
        $this->clockAt('2027-01-05 12:00');
        $this->book('15:00', [], '2027-01-19');
        $this->clockAt('2026-12-22 12:00');
        $done = Visits::book($this->salon, $this->booking('15:00', ['weeks' => 2, 'times' => 4]), (string) $this->salonOwner->getKey());
        $this->assertSame([['2027-01-05', '2027-02-02'], ['2027-01-19']], [array_map(fn ($v) => $v->dayText(), $done['more']), $done['left_out']]);
        $this->assertSame(3, Appointment::query()->where('repeat_id', $done['visit']->repeat_id)->count());
        // More than six together are never made.
        $this->assertCount(5, Visits::book($this->salon, $this->booking('18:00', ['weeks' => 1, 'times' => 20]), null)['more']);
    }

    public function test_the_queue_gives_numbers_and_the_first_who_is_free(): void
    {
        $this->book('12:10', ['lines' => [$this->line($this->facial, $this->mitu)]]);
        [$one, $two, $three, $four] = [$this->walkIn(), $this->walkIn(null, ['name' => 'করিম']), $this->walkIn(), $this->walkIn($this->mitu)];
        $this->assertSame([1, 2, 3, 4], [$one->serial, $two->serial, $three->serial, $four->serial]);
        $this->assertSame(['12:00', '12:20', '12:40', '13:10'], array_map($this->turn(...), [$one, $two, $three, $four]));
        $this->assertSame(['সিরিয়াল ১', 'করিম', null], [$one->name(), $two->name(), $two->party_id]);
        $this->assertSame('waiting', $this->stateOf($one));

        // The first one sits down late and takes longer: everybody after moves with it.
        $this->clockAt('2026-12-22 12:05');
        Visits::start($one);
        $this->assertSame(['12:05-12:25 শিরিন আক্তার'], $this->linesOf($one));
        $this->assertSame('12:25', $this->turn($two));
        $this->clockAt('2026-12-22 12:30');
        $this->assertSame(['12:35', '12:55'], [$this->turn($two), $this->turn($three)]);
        Visits::done($one);
        $this->assertSame('12:30', $this->turn($two));
        $this->assertSame('একটু পরেই', VisitWords::wait(now()->getTimestamp()));
        $this->assertSame('প্রায় ২৫ মিনিট', VisitWords::wait(now()->addMinutes(21)->getTimestamp()));

        // A new day begins at one.
        $this->clockAt('2026-12-23 11:00');
        $this->assertSame(1, $this->walkIn()->serial);
    }

    public function test_after_hours_somebody_still_gets_a_number(): void
    {
        $this->clockAt('2026-12-22 19:50');
        $visit = $this->walkIn($this->shirin);
        $turn = DayPlan::of($this->salon, '2026-12-22')->turns[(string) $visit->id];
        $this->assertSame([true, '19:50'], [$turn['over'], VisitWords::clock($turn['from'])]);
        $key = (string) Str::uuid();
        $this->assertTrue($this->walkIn(null, ['key' => $key])->is($this->walkIn(null, ['key' => $key])));
    }

    public function test_a_booking_that_came_has_its_time_before_the_queue(): void
    {
        $booked = $this->book('12:20');
        $queue = $this->walkIn($this->shirin, ['lines' => [$this->line($this->facial, $this->shirin)]]);
        $this->assertSame('12:40', $this->turn($queue));
        Visits::came($booked);
        $this->assertSame([2, 'waiting'], [$booked->fresh()->serial, $this->stateOf($booked)]);
        $this->assertSame(['12:20', '12:40'], [$this->turn($booked), $this->turn($queue)]);
    }

    public function test_the_steps_and_one_step_back(): void
    {
        $visit = $this->book('12:20', ['lines' => [$this->line($this->haircut)]]);
        $this->assertRefused('too_early', fn () => Visits::noShow($visit));
        Visits::came($visit);
        $this->assertFalse((bool) $visit->lines()->value('held'));
        Visits::back($visit->fresh());
        $this->assertSame(['planned', true, 1, null], [$this->stateOf($visit), (bool) $visit->lines()->value('held'), $visit->fresh()->serial, $visit->fresh()->came_at]);

        Visits::start($visit->fresh(), [(string) $visit->lines()->value('id') => (string) $this->mitu->id]);
        $this->assertSame(['active', ['12:00-12:20 মিতু রানী']], [$this->stateOf($visit), $this->linesOf($visit)]);
        $this->assertSame('12:20', VisitWords::clock($visit->fresh()->booked_at));
        $this->assertRefused('state', fn () => Visits::cancel($visit->fresh(), 'customer'));
        Visits::done($visit->fresh());
        $this->assertSame('completed', $this->stateOf($visit));

        foreach (['done', 'start', 'came'] as $step) {
            $this->assertRefused('state', fn () => Visits::$step($visit->fresh()));
        }

        Visits::back($visit->fresh());
        $this->assertSame(['active', null], [$this->stateOf($visit), $visit->fresh()->done_at]);
        Visits::back($visit->fresh());
        Visits::back($visit->fresh());
        $this->assertSame(['planned', ['12:20-12:40 মিতু রানী']], [$this->stateOf($visit), $this->linesOf($visit)]);

        $this->clockAt('2026-12-22 12:40');
        $this->assertTrue($visit->fresh()->isLate(15));
        $this->assertFalse($visit->fresh()->isLate(30));
        $this->assertSame('planned', $this->stateOf($visit), 'Late is only said.');
        Visits::noShow($visit->fresh());
        $this->assertSame('no_show', $this->stateOf($visit));
        // Then came after all.
        Visits::back($visit->fresh());
        $this->assertSame('waiting', $this->stateOf($visit));
        $this->assertRefused('cancelled_by', fn () => Visits::cancel($visit->fresh(), 'nobody'));
        Visits::cancel($visit->fresh(), 'customer');
        $this->assertSame(['cancelled', 'customer'], [$this->stateOf($visit), $visit->fresh()->cancelled_by]);
        $this->assertNull(Visits::backTo($visit->fresh()));
        $this->book('12:45');
    }

    public function test_a_step_back_never_takes_a_time_that_was_given_away(): void
    {
        $visit = $this->book('15:00');
        Visits::came($visit);
        // Somebody else gets the time: the waiting one is laid out again behind it only while it waits.
        AppointmentLine::query()->where('appointment_id', $visit->id)->update(['starts_at' => now()->addHours(6), 'ends_at' => now()->addHours(6)->addMinutes(20)]);
        $other = $this->book('16:00');
        AppointmentLine::query()->where('appointment_id', $other->id)->update(['starts_at' => $visit->booked_at, 'ends_at' => $visit->booked_at->addMinutes(20)]);
        $this->assertRefused('taken_now', fn () => Visits::back($visit->fresh()));
        $this->assertSame('waiting', $this->stateOf($visit));
    }

    public function test_other_days(): void
    {
        $tomorrow = $this->book('11:00', [], '2026-12-23');
        $this->assertRefused('not_today', fn () => Visits::came($tomorrow));
        $this->assertRefused('not_today', fn () => Visits::done($tomorrow));
        Visits::cancel($tomorrow, 'salon');

        // Forgotten yesterday: written as done with the times of the plan.
        $visit = $this->book('15:00');
        $this->clockAt('2026-12-23 10:00');
        Visits::done($visit->fresh());
        $this->assertSame(['completed', '15:20', '2026-12-22'], [$this->stateOf($visit), VisitWords::clock($visit->fresh()->done_at), $visit->operation->fresh()->ends_on->toDateString()]);
        $this->assertNull(Visits::backTo($visit->fresh()));
    }

    public function test_a_change_looks_for_the_time_again(): void
    {
        $visit = $this->book('15:00');
        $this->book('16:00');
        $data = ['day' => '2026-12-22', 'time' => '16:10', 'lines' => [$this->line($this->haircut, $this->shirin)], 'note' => 'ছোট করে'];
        $this->assertRefused('taken', fn () => Visits::change($visit, $data));
        // It is not in its own way.
        Visits::change($visit, ['time' => '15:10'] + $data);
        $this->assertSame([['15:10-15:30 শিরিন আক্তার'], 'ছোট করে', '15:10'], [$this->linesOf($visit), $visit->fresh()->note, VisitWords::clock($visit->fresh()->booked_at)]);

        // The price it was written with stays, that of a new service is today's.
        Services::prices($this->salon, [(string) $this->haircut->id => 30000]);
        Visits::change($visit->fresh(), ['day' => '2026-12-23', 'time' => '11:00', 'lines' => [$this->line($this->haircut, $this->shirin), $this->line($this->haircut, $this->mitu)]]);
        $this->assertSame([20000, 30000], array_column(Visits::toBill($visit), 'price_paisa'));
        $this->assertSame(['2026-12-23', '2026-12-23'], [$visit->fresh()->dayText(), $visit->operation->fresh()->starts_on->toDateString()]);
        $this->assertSame(2, AuditLog::query()->where('event', 'service.salon.appointment.updated')->count());
        $this->assertRefused('past', fn () => Visits::change($visit->fresh(), ['day' => '2026-12-20'] + $data));
    }

    public function test_a_service_is_added_while_the_person_sits(): void
    {
        $visit = $this->walkIn();
        Visits::start($visit->fresh());
        $with = $visit->lines()->first()->staff_id;
        $this->clockAt('2026-12-22 12:10');
        Visits::change($visit->fresh(), ['lines' => [$this->line($this->haircut), $this->line($this->facial, $this->mitu)]]);
        $this->assertSame([['12:00', $with], ['12:20', (string) $this->mitu->id]], $visit->lines()->get()->map(fn ($l) => [VisitWords::clock($l->starts_at), $l->staff_id])->all());
        $this->assertSame('13:20', VisitWords::clock($visit->fresh()->ends_at));
        Visits::done($visit->fresh());
        $this->assertRefused('state', fn () => Visits::change($visit->fresh(), ['lines' => [$this->line($this->haircut)]]));
    }

    public function test_a_bill_finishes_the_visit_and_goes_with_it(): void
    {
        [$bill, $other] = [(string) Str::uuid(), (string) Str::uuid()];
        $visit = $this->walkIn();
        Visits::billed($visit, $bill);
        $this->assertSame(['completed', $bill], [$this->stateOf($visit), $visit->fresh()->salon_bill_id]);
        Visits::billed($visit->fresh(), $bill);
        $this->assertRefused('billed', fn () => Visits::billed($visit->fresh(), $other));
        $this->assertNull(Visits::backTo($visit->fresh()));
        $this->assertCount(0, DayBoard::unbilled($this->salon));

        Visits::unbilled($bill);
        $this->assertSame(['completed', null], [$this->stateOf($visit), $visit->fresh()->salon_bill_id]);
        $this->assertCount(1, DayBoard::unbilled($this->salon));
        Visits::noBill($visit->fresh(), 'আগের কাজ ঠিক করে দেওয়া');
        $this->assertCount(0, DayBoard::unbilled($this->salon));
        Visits::noBill($visit->fresh(), null);
        $this->assertCount(1, DayBoard::unbilled($this->salon));

        $gone = $this->book('15:00');
        Visits::cancel($gone, 'customer');
        $this->assertRefused('not_to_bill', fn () => Visits::billed($gone->fresh(), $other));
        $this->assertRefused('not_to_bill', fn () => Visits::billed($this->book('15:00', [], '2026-12-23'), $other));
    }

    public function test_a_day_off_with_bookings_is_told(): void
    {
        $visit = $this->book('15:00', ['lines' => [$this->line($this->haircut, $this->shirin), $this->line($this->haircut, $this->mitu)]], '2026-12-24');
        $this->book('07:00', ['outside' => true], '2026-12-25');
        $this->assertSame([], DayBoard::clashes($this->salon));
        Staff::dayOff($this->shirin, '2026-12-24', '2026-12-24', (string) $this->salonOwner->getKey());
        $found = DayBoard::clashes($this->salon);
        $this->assertSame([[(string) $visit->id, 'শিরিন আক্তার']], array_map(fn (array $c) => [(string) $c['visit']->id, $c['names']], $found));
        Staff::setActive($this->mitu, false);
        $this->assertSame('শিরিন আক্তার, মিতু রানী', DayBoard::clashes($this->salon)[0]['names']);
    }

    /** @return list<string> free beginnings of a hair cut with শিরিন */
    private function starts(string $day = '2026-12-22'): array
    {
        return array_map(VisitWords::clock(...), DayPlan::of($this->salon->fresh(), $day)->starts([['service' => $this->haircut, 'minutes' => 20, 'staff' => (string) $this->shirin->id]]));
    }
}
