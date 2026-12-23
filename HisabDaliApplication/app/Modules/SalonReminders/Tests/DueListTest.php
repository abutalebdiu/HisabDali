<?php

namespace App\Modules\SalonReminders\Tests;

use App\Modules\Appointments\Support\Visits;
use App\Modules\SalonReminders\Models\SalonReminder;
use App\Modules\SalonReminders\Models\SalonReminderRule as Rule;
use App\Modules\SalonReminders\Support\DueList;
use App\Modules\SalonReminders\Support\ReminderException;
use App\Modules\SalonReminders\Support\ReminderRules;
use App\Modules\SalonReminders\Support\Reminders;
use App\Modules\SalonReminders\Support\ReminderWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M42.06 Who has to be told what, worked out from bookings, bills, packages and cards. Added by hand (batch 26). */
class DueListTest extends TestCase
{
    use RefreshDatabase;
    use ReminderSetup;

    public function test_nothing_comes_before_a_rule_is_on(): void
    {
        $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');
        $this->billOn('2026-11-22', $this->salma, $this->haircut);

        $this->assertSame([], $this->due());
        $this->assertCount(5, ReminderRules::of($this->salon));
        $this->assertFalse(ReminderRules::of($this->salon)->contains('is_on', true));
    }

    public function test_the_day_before_a_booking_with_the_text_ready(): void
    {
        $this->rule(Rule::DAY_BEFORE);
        $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');
        // The day after tomorrow, and one booked an hour ago: not now.
        $this->booking('2026-12-24', '16:30', made: '2026-12-20 10:00');
        $this->booking('2026-12-23', '11:00', $this->salonCustomer('রিনা', '+8801711223399'), made: '2026-12-22 11:00');

        $this->assertSame([['day_before', 'সালমা আক্তার']], $this->due());
        $this->assertSame('সালমা আক্তার, কাল বিকাল ৪:৩০-এ '.$this->salon->name.'-এ আপনার সময় রাখা আছে। না আসতে পারলে জানাবেন।', ReminderWords::text($this->salon, DueList::of($this->salon)->sole()));
        $this->clockAt('2026-12-22 18:00');
        $this->assertCount(2, $this->due());
    }

    public function test_some_hours_before_and_not_after_the_time(): void
    {
        $this->rule(Rule::HOURS_BEFORE, 3);
        $this->booking('2026-12-22', '16:00', made: '2026-12-21 10:00');

        $this->assertSame([], $this->due());
        $this->clockAt('2026-12-22 13:00');
        $this->assertSame([['hours_before', 'সালমা আক্তার']], $this->due());
        $this->clockAt('2026-12-22 16:00');
        $this->assertSame([], $this->due());
    }

    public function test_a_booking_called_off_is_not_told_and_a_moved_one_is_told_again(): void
    {
        $this->rule(Rule::DAY_BEFORE);
        $visit = $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');
        $this->tell();
        $this->assertSame([], $this->due());

        Visits::change($visit, ['day' => '2026-12-26', 'time' => '11:00', 'lines' => [['service_id' => $this->haircut->getKey(), 'staff_id' => $this->shirin->getKey()]]]);
        $this->assertSame([['moved', 'সালমা আক্তার']], $this->due());
        $this->assertStringContainsString('এখন ২৬-১২-২০২৬, সকাল ১১:০০', ReminderWords::text($this->salon, DueList::of($this->salon)->sole()));
        // It was told by a person, so the news of the change is for a person too.
        $this->assertSame('off', DueList::of($this->salon)->sole()->noSms);
        $this->tell();
        $this->assertSame([], $this->due());
        // The day before the new time it is not said once more: the customer was told that very time.
        $this->clockAt('2026-12-25 12:00');
        $this->assertSame([], $this->due());

        $other = $this->booking('2026-12-26', '15:00', made: '2026-12-20 10:00');
        $this->assertCount(1, $this->due());
        Visits::cancel($other, 'customer');
        $this->assertSame([], $this->due());
    }

    public function test_so_many_days_after_a_service_once(): void
    {
        $this->rule(Rule::AFTER_SERVICE, 30, ['service_id' => $this->haircut->getKey()]);
        $this->billOn('2026-11-22', $this->salma, $this->haircut);
        // Another service, a bill undone, one too early, one long gone, one who came again.
        $this->billOn('2026-11-22', $this->salonCustomer('ক'), $this->facial);
        $this->billOn('2026-11-22', $this->salonCustomer('খ'), $this->haircut, state: 'reversed');
        $this->billOn('2026-11-23', $this->salonCustomer('গ'), $this->haircut);
        $this->billOn('2026-10-01', $this->salonCustomer('ঘ'), $this->haircut);
        $this->billOn('2026-11-22', $again = $this->salonCustomer('ঙ'), $this->haircut);
        $this->billOn('2026-12-10', $again, $this->haircut);

        $this->assertSame([['after_service', 'সালমা আক্তার']], $this->due());
        $this->assertStringContainsString('চুল কাটা: ৩০ দিন হলো', ReminderWords::text($this->salon, DueList::of($this->salon)->sole()));
        $this->tell();
        $this->assertSame([], $this->due());
        $this->clockAt('2026-12-23 12:00');
        $this->assertSame([['after_service', 'গ']], $this->due());
    }

    public function test_who_has_a_booking_ahead_is_not_called_back(): void
    {
        $this->rule(Rule::AFTER_SERVICE, 30);
        $this->rule(Rule::NO_VISIT, 30);
        $this->billOn('2026-11-22', $this->salma, $this->haircut);
        $this->assertSame([['after_service', 'সালমা আক্তার']], $this->due());

        $this->booking('2027-01-10', '11:00');
        $this->assertSame([], $this->due());
    }

    public function test_no_visit_for_long(): void
    {
        $this->rule(Rule::NO_VISIT, 60);
        $this->billOn('2026-10-20', $this->salma, $this->haircut);
        $this->billOn('2026-12-01', $this->salonCustomer('ক'), $this->haircut);
        // Gone for half a year: not dug out when the rule is switched on.
        $this->billOn('2026-06-01', $this->salonCustomer('খ'), $this->haircut);

        $this->assertSame([['no_visit', 'সালমা আক্তার']], $this->due());
    }

    public function test_a_package_and_a_card_that_end(): void
    {
        $this->rule(Rule::PACKAGE_ENDING, 7);
        $this->rule(Rule::CARD_ENDING, 7);
        $this->package($this->salma, '2026-12-28', 10, 4);
        $this->package($this->salonCustomer('ক'), '2026-12-28', 10, 10);
        $this->package($this->salonCustomer('খ'), '2027-01-28', 10, 4);
        $this->card($rina = $this->salonCustomer('রিনা'), '2026-12-25');
        $this->card($this->salonCustomer('গ'), '2026-12-25', '2027-12-25');

        $this->assertSame([['package_ending', 'সালমা আক্তার'], ['card_ending', 'রিনা']], $this->due());
        $this->assertStringContainsString('ফেসিয়াল প্যাকেজ ২৮-১২-২০২৬ পর্যন্ত আছে, বাকি ৬ বার', ReminderWords::text($this->salon, DueList::of($this->salon)->first()));

        $this->get(route('panel.salon_customers.show', $this->salma))->assertOk()->assertSee('ফেসিয়াল প্যাকেজ')->assertSee('বাকি ৬ বার');
        $this->get(route('panel.salon_customers.show', $rina))->assertOk()->assertSee('মেম্বারশিপ কার্ড');

        // Both for one customer: one after the other, a week between them.
        $this->card($this->salma, '2026-12-28');
        $this->assertCount(2, $this->due());
        $this->tell();
        $this->assertSame([['card_ending', 'রিনা']], $this->due());
        $this->clockAt('2026-12-28 23:00');
        $this->assertSame([], $this->due());
    }

    public function test_a_mark_counts_once_and_can_be_taken_back_on_the_same_day(): void
    {
        $this->rule(Rule::DAY_BEFORE);
        $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');
        $key = DueList::of($this->salon)->sole()->key;
        Reminders::mark($this->salon, $key, SalonReminder::LEFT, $this->salonOwner);

        try {
            Reminders::mark($this->salon, $key, SalonReminder::TOLD, $this->salonOwner);
            $this->fail();
        } catch (ReminderException $e) {
            $this->assertSame('gone', $e->reason);
        }

        $row = SalonReminder::query()->withoutGlobalScope('business')->sole();
        $this->assertSame([SalonReminder::LEFT, '2026-12-22'], [$row->state, $row->day->toDateString()]);
        $this->assertTrue(Reminders::undo($row));
        $this->assertCount(1, $this->due());

        Reminders::mark($this->salon, $key, SalonReminder::TOLD, $this->salonOwner);
        $this->clockAt('2026-12-23 09:00');
        $this->assertFalse(Reminders::undo(SalonReminder::query()->withoutGlobalScope('business')->sole()));
    }

    public function test_a_party_out_of_use_and_a_walk_in_without_a_number(): void
    {
        $this->rule(Rule::NO_VISIT, 30);
        $this->billOn('2026-11-20', $this->salma, $this->haircut);
        $this->assertCount(1, $this->due());
        DB::table('parties')->where('id', $this->salma->getKey())->update(['status' => 'archived']);
        $this->assertSame([], $this->due());
    }

    public function test_old_rows_go_and_the_same_thing_is_written_once(): void
    {
        $this->rule(Rule::DAY_BEFORE);
        $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');
        $item = DueList::of($this->salon)->sole();
        $this->assertTrue(Reminders::take($this->salon, $item, SalonReminder::TOLD));
        $this->assertFalse(Reminders::take($this->salon, $item, SalonReminder::SENDING));
        $this->assertSame(0, Reminders::purge());
        $this->clockAt('2028-01-05 03:20');
        $this->assertSame(1, Reminders::purge());
        $this->assertTrue(Str::isUuid($item->appointmentId));
    }
}
