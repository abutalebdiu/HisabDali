<?php

namespace App\Modules\TravelBookings\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Schedule;
use App\Models\Voucher;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Support\Bookings;
use App\Modules\TravelBookings\Support\DueList;
use App\Modules\TravelBookings\Support\DueNews;
use App\Modules\TravelBookings\Support\Dues;
use App\Modules\TravelBookings\Support\Payments;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\TravelPackages\Support\TravelException;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M44.03 Bookings, seats, instalments and the books of a travel agency. Added by hand (batch 27). */
class TravelBookingTest extends TestCase
{
    use BookingSetup;
    use RefreshDatabase;

    public function test_a_booking_holds_seats_and_keeps_its_price(): void
    {
        $key = (string) Str::uuid();
        $data = ['counts' => [(string) $this->adult->getKey() => 2, (string) $this->infant->getKey() => 1], 'key' => $key];
        $booking = $this->book($data);
        $this->assertTrue($booking->is($this->book($data)), 'the same form twice');
        $this->assertSame([1, 'active', 32000000, 3], [TravelBooking::query()->count(), $booking->fresh()->state, $booking->total_paisa, $booking->lines()->count()]);
        $this->assertSame('active', $booking->operation->fresh()->status);
        $this->assertStringStartsWith('TV-', $booking->number());
        // The baby has no seat.
        $this->assertSame(2, Bookings::taken($this->group));

        // Another price of the group does not reach the booking.
        $this->adult->forceFill(['price_paisa' => 20000000])->save();
        $this->assertSame(32000000, (int) $booking->fresh()->total_paisa);
        $this->assertSame(0, Voucher::query()->count(), 'nothing in the books before money comes');
    }

    public function test_never_more_seats_than_there_are_and_the_waiting_list(): void
    {
        $adult = (string) $this->adult->getKey();
        $this->book(['counts' => [$adult => 9]]);
        $this->refused('no_seats', fn () => $this->book());
        $first = $this->book(['wait' => true]);
        $second = $this->book(['counts' => [$adult => 1], 'wait' => true]);
        // One seat is free, so a booking for one gets it at once.
        $this->assertSame(['waiting', 'active', 10], [$first->fresh()->state, $second->fresh()->state, Bookings::taken($this->group)]);
        $third = $this->book(['counts' => [$adult => 1], 'wait' => true]);
        $this->assertSame('waiting', $third->state);
        $this->refused('no_seats_change', fn () => Bookings::seat($first, false, (string) $this->agencyOwner->getKey()));
        $this->refused('money_waiting', fn () => $this->pay($first, 100));

        // Two seats are given up: the first in the list is asked first, another one only when somebody says so.
        Bookings::cancel($second, 'এবার আর যাবেন না', (string) $this->agencyOwner->getKey());
        $this->assertTrue(Bookings::nextInLine($this->group->fresh())->is($third), 'only one seat is free, the first needs two');
        $nine = TravelBooking::query()->where('state', 'active')->sole();
        $draft = Bookings::draft($nine, ['lines' => [(string) $nine->lines()->first()->getKey() => ['out' => true]]]);
        Bookings::change($nine, ['lines' => [(string) $nine->lines()->first()->getKey() => ['out' => true]]], $draft['seen'], (string) $this->agencyOwner->getKey());
        $this->assertTrue(Bookings::nextInLine($this->group->fresh())->is($first));
        $this->refused('not_first', fn () => Bookings::seat($third, false, (string) $this->agencyOwner->getKey()));
        Bookings::seat($third, true, (string) $this->agencyOwner->getKey());
        $this->assertSame(['active', 9], [$third->fresh()->state, Bookings::taken($this->group)]);
        $this->assertSame('waiting', $first->fresh()->state);
        // A group with bookings cannot be cancelled, nor made smaller than what is taken.
        $this->expectException(TravelException::class);
        Groups::move($this->group, TravelGroup::CANCELLED, (string) $this->agencyOwner->getKey(), 'কেউ যাচ্ছেন না');
    }

    /** The row of the group is locked before seats are counted: a second person waits for the first. */
    public function test_the_group_is_locked_before_seats_are_counted(): void
    {
        $order = [];
        DB::listen(function ($query) use (&$order) {
            foreach (['lock' => 'from "travel_groups" where "travel_groups"."id" = ? limit 1 for update', 'count' => 'from "travel_booking_lines" as "l"', 'write' => 'insert into "travel_bookings"'] as $what => $sql) {
                str_contains($query->sql, $sql) && ! in_array($what, $order, true) && $order[] = $what;
            }
        });
        $this->book();
        $this->assertSame(['lock', 'count', 'write'], $order);
    }

    /** Two real connections: the second waits for the first, and then finds no seat. */
    public function test_two_at_once_never_get_the_last_seats(): void
    {
        $was = DB::getDefaultConnection();
        foreach (['one', 'two'] as $name) {
            config(['database.connections.'.$name => config('database.connections.'.$was)]);
        }
        [$one, $two] = [DB::connection('one'), DB::connection('two')];
        $id = array_map(fn () => (string) Str::uuid(), array_flip(['user', 'business', 'party', 'group_op', 'booking_op', 'package', 'group', 'price', 'booking', 'line']));
        $of = ['business_id' => $id['business']];

        try {
            $one->table('users')->insert(['id' => $id['user'], 'name' => 'দুইজন', 'password' => 'x']);
            $one->table('businesses')->insert(['id' => $id['business'], 'owner_id' => $id['user'], 'name' => 'এক সাথে', 'type' => 'travel', 'district' => 'dhaka', 'upazila' => 'সাভার']);
            $one->table('parties')->insert($of + ['id' => $id['party'], 'name' => 'করিম', 'status' => 'active']);
            $one->table('operations')->insert($of + ['id' => $id['group_op'], 'operation_type' => 'travel_group', 'code' => 'TG-T', 'title' => 'গ্রুপ', 'status' => 'active', 'starts_on' => '2027-03-10']);
            $one->table('travel_packages')->insert($of + ['id' => $id['package'], 'kind' => 'tour', 'name' => 'ট্যুর', 'days' => 3]);
            $one->table('travel_groups')->insert($of + ['id' => $id['group'], 'operation_id' => $id['group_op'], 'package_id' => $id['package'], 'name' => 'গ্রুপ', 'departs_on' => '2027-03-10', 'returns_on' => '2027-03-12', 'seats' => 1, 'state' => 'active']);
            $one->table('travel_prices')->insert($of + ['id' => $id['price'], 'group_id' => $id['group'], 'price_paisa' => 100]);
            $two->statement("set lock_timeout = '150ms'");
            $book = function () use ($id, $was): void {
                DB::setDefaultConnection('two');
                try {
                    Bookings::make(Business::query()->findOrFail($id['business']), ['group_id' => $id['group'], 'party_id' => $id['party'], 'counts' => [$id['price'] => 1], 'plan' => ['kind' => 'once'], 'key' => (string) Str::uuid()], $id['user']);
                } finally {
                    DB::setDefaultConnection($was);
                }
            };

            $one->beginTransaction();
            DB::setDefaultConnection('one');
            Groups::lock(TravelGroup::query()->withoutGlobalScope('business')->findOrFail($id['group']));
            DB::setDefaultConnection($was);
            $one->table('operations')->insert($of + ['id' => $id['booking_op'], 'operation_type' => 'travel_booking', 'code' => 'TV-T', 'title' => 'বুকিং', 'status' => 'active', 'starts_on' => '2026-12-23']);
            $one->table('travel_bookings')->insert($of + ['id' => $id['booking'], 'operation_id' => $id['booking_op'], 'group_id' => $id['group'], 'party_id' => $id['party'], 'state' => 'active']);
            $one->table('travel_booking_lines')->insert($of + ['id' => $id['line'], 'booking_id' => $id['booking'], 'price_paisa' => 100]);

            try {
                $book();
                $this->fail('The second did not wait for the first.');
            } catch (QueryException $e) {
                $this->assertSame('55P03', $e->getCode());
            }
            $one->commit();
            $this->refused('no_seats', $book);
        } finally {
            DB::setDefaultConnection($was);
            while ($one->transactionLevel() > 0) {
                $one->rollBack();
            }
            while ($two->transactionLevel() > 0) {
                $two->rollBack();
            }
            foreach (['travel_bookings', 'travel_groups', 'travel_packages', 'operations', 'parties'] as $table) {
                $one->table($table)->where('business_id', $id['business'])->delete();
            }
            $one->table('businesses')->where('id', $id['business'])->delete();
            $one->table('users')->where('id', $id['user'])->delete();
            DB::purge('one');
            DB::purge('two');
        }
    }

    public function test_money_pays_the_oldest_first_and_stands_on_2160(): void
    {
        $booking = $this->book(['plan' => ['kind' => 'months', 'first_paisa' => 5000000, 'times' => 2, 'from_on' => '2027-01-23']]);
        $this->assertSame([['due_on' => '2026-12-23', 'paisa' => 5000000], ['due_on' => '2027-01-23', 'paisa' => 12000000], ['due_on' => '2027-02-23', 'paisa' => 12000000]], Dues::rows($booking->dues()->get()));
        $this->assertMoney(['state' => 'ok', 'left' => 29000000], $booking);

        $voucher = $this->pay($booking, 60000);
        $this->assertSame(['travel_receipt', (string) $this->group->operation_id, (string) $this->rahim->getKey()], [$voucher->voucher_type, (string) $voucher->operation_id, (string) $voucher->party_id]);
        $this->assertStringStartsWith('TM', $voucher->number);
        $this->assertBooks([60000, -60000, 0, 0, 0]);
        $this->assertEquals(-60000, $this->ledger('2160', $booking->operation_id), 'by booking');
        $this->assertMoney(['state' => 'ahead', 'paid' => 6000000, 'left' => 23000000], $booking);
        $this->assertSame(['paid', 'ahead', 'ahead'], array_column(Payments::of($booking->fresh())['rows'], 'state'));
        $this->refused('receive_more', fn () => $this->pay($booking, 230001));

        // A month later the second one is late.
        $this->travelClock('2027-02-02 10:00');
        $this->assertMoney(['state' => 'late', 'late' => 11000000, 'late_days' => 10], $booking);

        // Taken back: the first one is open again.
        Vouchers::reverse($voucher, 'ভুল লেখা হয়েছিল', (string) $this->agencyOwner->getKey());
        $this->assertBooks([0, 0, 0, 0, 0]);
        $this->assertMoney(['state' => 'late', 'late' => 17000000, 'late_days' => 41], $booking);
        $this->pay($booking, 290000);
        $this->assertMoney(['state' => 'paid', 'left' => 0], $booking);
        $this->refused('nothing_due', fn () => $this->pay($booking, 1));
    }

    public function test_the_instalments_are_days_in_the_calendar_and_one_notice_a_day(): void
    {
        $booking = $this->book(['plan' => ['kind' => 'own', 'rows' => [['due_on' => '2027-02-10', 'paisa' => null], ['due_on' => '2026-12-23', 'paisa' => 5000000], ['due_on' => '2027-01-10', 'paisa' => 10000000]]]]);
        $days = fn () => DB::table('schedule_occurrences')->where('schedule_id', $booking->fresh()->schedule_id)->orderBy('due_on')->pluck('status', 'due_on')->all();
        $this->assertSame(['2026-12-23' => 'pending', '2027-01-10' => 'pending', '2027-02-10' => 'pending'], $days());
        $voucher = $this->pay($booking, 50000);
        $this->assertSame(['2026-12-23' => 'done', '2027-01-10' => 'pending', '2027-02-10' => 'pending'], $days());
        Vouchers::reverse($voucher, 'ভুল লেখা হয়েছিল', (string) $this->agencyOwner->getKey());
        $this->assertSame('pending', $days()['2026-12-23']);

        // The nightly work makes no day of its own, and the morning job leaves the news to DueNews.
        ScheduleEngine::generate(Schedule::query()->findOrFail($booking->fresh()->schedule_id));
        $this->assertCount(3, $days());
        ReminderJob::run('2026-12-23');
        $this->assertSame(0, DB::table('notifications')->count());
        $this->assertSame([1, 0], [DueNews::run(), DueNews::run()], 'once a day');
        $note = DB::table('notifications')->where('type', 'travel.instalment_due')->where('channel', 'in_app')->first();
        $this->assertSame(['যাত্রার কিস্তি', 'আজ ১টি কিস্তির দিন।'], [$note->title, $note->body]);
        TravelSettings::save($this->agency->fresh(), ['booking_notice' => false]);
        $this->travelClock('2026-12-24 08:00');
        $this->assertSame(0, DueNews::run());

        // Paid in full: nothing is left in the calendar.
        $this->pay($booking, 290000);
        $this->assertSame('completed', DB::table('schedules')->where('id', $booking->fresh()->schedule_id)->value('status'));
        $this->assertSame(['2026-12-23' => 'done'], $days());
    }

    public function test_a_plan_has_to_add_up(): void
    {
        $rows = fn (?int $a, ?int $b) => ['kind' => 'own', 'rows' => [['due_on' => '2026-12-25', 'paisa' => $a], ['due_on' => '2027-01-25', 'paisa' => $b]]];
        $this->refused('dues_sum', fn () => $this->book(['plan' => $rows(100, 200)]));
        $this->refused('dues_rest', fn () => $this->book(['plan' => $rows(null, null)]));
        $this->refused('dues_first', fn () => $this->book(['plan' => ['kind' => 'months', 'first_paisa' => 29000001, 'times' => 2]]));
        $this->refused('dues_times', fn () => $this->book(['plan' => ['kind' => 'months', 'first_paisa' => 100, 'times' => 0]]));
        $this->refused('dues_from', fn () => $this->book(['plan' => ['kind' => 'months', 'first_paisa' => 100, 'times' => 2, 'from_on' => '2026-12-23']]));
        $this->assertSame(0, TravelBooking::query()->count());
        // Three equal parts of a sum that does not divide.
        $this->assertSame([9666600, 9666600, 9666800], array_column(Dues::plan(29000000, ['kind' => 'months', 'times' => 3]), 'paisa'));

        $booking = $this->book(['plan' => $rows(1000000, null)]);
        Dues::change($booking, ['kind' => 'months', 'first_paisa' => 0, 'times' => 2, 'from_on' => '2027-03-01'], (string) $this->agencyOwner->getKey());
        $this->assertSame([['due_on' => '2027-03-01', 'paisa' => 14500000], ['due_on' => '2027-04-01', 'paisa' => 14500000]], Dues::rows($booking->dues()->get()));
        $this->assertTrue(Dues::tooLate(Dues::rows($booking->dues()->get()), '2027-03-10'));
    }

    public function test_the_instalments_ahead_share_a_difference(): void
    {
        $rows = [['due_on' => '2026-12-01', 'paisa' => 50000], ['due_on' => '2027-01-10', 'paisa' => 50000], ['due_on' => '2027-02-10', 'paisa' => 50000]];
        $share = fn (int $paid, int $total) => array_column(Dues::share($rows, $paid, $total, '2026-12-23', '2027-03-10'), 'paisa', 'due_on');
        $this->assertSame(['2026-12-01' => 50000, '2027-01-10' => 80000, '2027-02-10' => 80000], $share(50000, 210000));
        $this->assertSame(['2026-12-01' => 50000, '2027-01-10' => 20000, '2027-02-10' => 20000], $share(50000, 90000));
        // What is paid of a row stays; the rest comes off the later one.
        $this->assertSame(['2026-12-01' => 50000, '2027-01-10' => 40000], $share(90000, 90000));
        // Less than what is paid: the last ones shrink, the customer gets the rest back.
        $this->assertSame(['2026-12-01' => 50000, '2027-01-10' => 10000], $share(150000, 60000));
        // Nothing ahead: one more row before the journey.
        $this->assertSame(['2026-12-01' => 50000, '2027-03-09' => 10000], array_column(Dues::share([$rows[0]], 0, 60000, '2026-12-23', '2027-03-10'), 'paisa', 'due_on'));
        foreach ([[0, 1], [150000, 10], [70000, 149999], [0, 150001], [120000, 0]] as [$paid, $total]) {
            $this->assertSame($total, array_sum($share($paid, $total)));
        }
    }

    public function test_people_prices_and_group_changed_before_the_journey(): void
    {
        $me = (string) $this->agencyOwner->getKey();
        $booking = $this->book(['plan' => ['kind' => 'months', 'first_paisa' => 9000000, 'times' => 2, 'from_on' => '2027-01-23']]);
        $this->pay($booking, 90000);
        $line = (string) $booking->lines()->first()->getKey();
        // One becomes a child, one more adult comes: 145000 + 120000 + 145000.
        $data = ['lines' => [$line => ['price_id' => (string) $this->child->getKey()]], 'counts' => [(string) $this->adult->getKey() => 1]];
        $draft = Bookings::draft($booking->fresh(), $data);
        $this->assertSame([41000000, 29000000, 9000000], [$draft['total'], $draft['was'], $draft['paid']]);
        $this->assertSame([9000000, 16000000, 16000000], array_column($draft['after'], 'paisa'));
        $this->assertSame(29000000, (int) $booking->fresh()->total_paisa, 'only looked at');
        $this->refused('see_again', fn () => Bookings::change($booking, $data, 'something else', $me));
        Bookings::change($booking, $data, $draft['seen'], $me);
        $this->assertSame([41000000, 3, 3], [(int) $booking->fresh()->total_paisa, $booking->lines()->count(), Bookings::taken($this->group)]);
        $this->assertBooks([90000, -90000, 0, 0, 0], 'nothing moves in the books');

        // To another group: a price of that group for everybody, its seats, and the money comes along.
        $april = $this->travelGroup($this->umrah, 'ওমরাহ এপ্রিল', '2027-04-10', '2027-04-24', 3);
        $this->refused('new_price', fn () => Bookings::draft($booking->fresh(), ['group_id' => (string) $april->getKey()]));
        $adult = (string) $april->prices->first()->getKey();
        $data = ['group_id' => (string) $april->getKey(), 'lines' => $booking->lines()->get()->mapWithKeys(fn ($l) => [(string) $l->getKey() => ['price_id' => $adult]])->all()];
        Bookings::change($booking, $data, Bookings::draft($booking->fresh(), $data)['seen'], $me);
        $this->assertSame([0, 3, 43500000], [Bookings::taken($this->group), Bookings::taken($april), (int) $booking->fresh()->total_paisa]);
        $this->assertMoney(['paid' => 9000000, 'left' => 34500000], $booking);
        $this->assertSame((string) $april->operation_id, (string) $this->pay($booking, 1000)->operation_id);
        $this->refused('no_seats_change', fn () => Bookings::draft($booking->fresh(), ['counts' => [$adult => 1]]));

        // Fewer people than paid for: the rest is to be given back, and can be.
        $gone = $booking->lines()->get()->take(2)->mapWithKeys(fn ($l) => [(string) $l->getKey() => ['out' => true]])->all();
        $this->pay($booking, 344000);
        Bookings::change($booking, ['lines' => $gone], Bookings::draft($booking->fresh(), ['lines' => $gone])['seen'], $me);
        $this->assertMoney(['total' => 14500000, 'left' => 0, 'over' => 29000000, 'state' => 'paid'], $booking);
        $this->refused('keep_cancelled', fn () => $this->giveBack($booking, 0, 10, 'ঠিক হয়েছে'));
        $this->refused('refund_more', fn () => $this->giveBack($booking, 290001));
        $this->giveBack($booking, 290000);
        $this->assertBooks([145000, -145000, 0, 0, 0]);
        $this->assertSame([1, 3], [$booking->lines()->count(), $booking->allLines()->count()], 'those who dropped out stay on the page');
    }

    public function test_cancelled_money_goes_back_in_parts_and_something_is_kept(): void
    {
        $booking = $this->book();
        $receipt = $this->pay($booking, 100000);
        $this->refused('refund_more', fn () => $this->giveBack($booking, 1));
        Bookings::cancel($booking, 'অসুস্থ, যেতে পারবেন না', (string) $this->agencyOwner->getKey());
        $this->assertSame([0, 'cancelled', 'cancelled'], [Bookings::taken($this->group), $booking->fresh()->state, $booking->operation->fresh()->status]);
        $this->assertMoney(['held' => 10000000, 'over' => 10000000, 'left' => 0, 'state' => 'cancelled'], $booking);
        $this->assertBooks([100000, -100000, 0, 0, 0], 'what was paid stays owed');
        $this->refused('state', fn () => $this->pay($booking, 10));
        $this->refused('keep_reason', fn () => $this->giveBack($booking, 0, 100));

        $this->giveBack($booking, 60000);
        $last = $this->giveBack($booking, 30000, 10000, 'ভিসার খরচ, কথা অনুযায়ী');
        $this->assertBooks([10000, 0, 0, 0, -10000]);
        $this->assertEquals(-10000, $this->ledger('4959', $this->group->operation_id), 'charges are read by group');
        $this->refused('refund_more', fn () => $this->giveBack($booking, 1));

        // The receipt only after what went back.
        $this->refused('refund_first', fn () => Vouchers::reverse($receipt, 'ভুল লেখা হয়েছিল'));
        Vouchers::reverse($last, 'ভুল লেখা হয়েছিল');
        $this->assertMoney(['held' => 4000000], $booking);
    }

    public function test_the_journey_becomes_income_once_and_goes_back_with_the_group(): void
    {
        $me = (string) $this->agencyOwner->getKey();
        $a = $this->book();
        $b = $this->book(['counts' => [(string) $this->child->getKey() => 1]]);
        $waits = $this->book(['counts' => [(string) $this->adult->getKey() => 8], 'wait' => true]);
        $cancelled = $this->book(['counts' => [(string) $this->child->getKey() => 1]]);
        $this->pay($a, 200000);
        $this->pay($b, 120000);
        $this->pay($cancelled, 5000);
        Bookings::cancel($cancelled, 'এবার আর যাবেন না', $me);
        $this->refused('not_left', fn () => Payments::income($this->group, $me));

        $this->travelClock('2027-03-12 09:00');
        $group = Groups::move($this->group, TravelGroup::TRAVELLING, $me);
        $this->assertSame(['completed', 'completed', 'waiting'], [$a->fresh()->state, $b->fresh()->state, $waits->fresh()->state]);
        $this->assertBooks([325000, -5000, 90000, -410000, 0]);
        $this->assertEquals(-410000, $this->ledger('4955', $group->operation_id), 'income by group');
        $this->assertSame('2027-03-10', $a->fresh()->income->voucher_date->toDateString(), 'the day of departure');
        $this->assertStringStartsWith('TI', $a->fresh()->income->number);
        $this->assertSame(0, Payments::income($group, $me), 'never twice');
        $this->assertMoney(['paid' => 20000000, 'left' => 9000000, 'held' => 0, 'state' => 'late'], $a);
        $this->assertSame(9000000, SalesBook::receivable((string) $this->agency->getKey(), (string) $this->rahim->getKey()));

        // Money after the journey lowers the due of the customer.
        $later = $this->pay($a, 40000);
        $this->assertBooks([365000, -5000, 50000, -410000, 0]);
        $this->assertMoney(['paid' => 24000000, 'left' => 5000000], $a);
        $this->refused('state', fn () => Bookings::cancel($a, 'আর যেতে চান না', $me));
        $this->refused('later_first', fn () => Groups::move($group, TravelGroup::ACTIVE, $me));
        $this->assertSame(['travelling', 'completed'], [$group->fresh()->state, $a->fresh()->state], 'all or nothing');

        Vouchers::reverse($later, 'ভুল লেখা হয়েছিল');
        Groups::move($group, TravelGroup::ACTIVE, $me);
        $this->assertBooks([325000, -325000, 0, 0, 0]);
        $this->assertSame(['active', null], [$a->fresh()->state, $a->fresh()->income_voucher_id]);
        $this->assertMoney(['paid' => 20000000, 'left' => 9000000, 'state' => 'late'], $a);
    }

    public function test_income_by_hand_and_its_reversal_from_the_page_of_vouchers(): void
    {
        $me = (string) $this->agencyOwner->getKey();
        TravelSettings::save($this->agency->fresh(), ['booking_income_auto' => false]);
        $booking = $this->book();
        $receipt = $this->pay($booking, 290000);
        $this->travelClock('2027-03-10 09:00');
        $group = Groups::move($this->group, TravelGroup::TRAVELLING, $me);
        $this->assertBooks([290000, -290000, 0, 0, 0]);
        $this->assertSame([1, 1, 0], [Payments::notIncome($group), Payments::income($group, $me), Payments::notIncome($group)]);
        $this->refused('income_first', fn () => Vouchers::reverse($receipt, 'ভুল লেখা হয়েছিল'));
        Vouchers::reverse($booking->fresh()->income, 'হিসাবরক্ষক বলেছেন');
        $this->assertSame([null, 1], [$booking->fresh()->income_voucher_id, Payments::notIncome($group)]);
        $this->assertBooks([290000, -290000, 0, 0, 0]);
        $this->assertSame(1, Payments::income($group, $me));
        $this->assertBooks([290000, 0, 0, -290000, 0]);
    }

    /** A customer who pays what is owed on the page of collections is not asked twice. */
    public function test_dues_paid_as_a_usual_collection_count(): void
    {
        $me = (string) $this->agencyOwner->getKey();
        $booking = $this->book();
        $this->travelClock('2027-03-10 09:00');
        Groups::move($this->group, TravelGroup::TRAVELLING, $me);
        $this->assertMoney(['left' => 29000000], $booking);
        SalesService::createCollection($this->agency, ['voucher_date' => '2027-03-10', 'party_id' => (string) $this->rahim->getKey(), 'payments' => [['account_id' => $this->cash(), 'amount' => '200000']], 'allocate' => false], $me);
        $this->assertMoney(['left' => 9000000, 'paid' => 20000000], $booking);
        $this->refused('receive_more', fn () => $this->pay($booking, 100000));
        $this->pay($booking, 90000);
        $this->assertEquals(0, $this->ledger('1100'));
        $this->assertMoney(['left' => 0, 'state' => 'paid'], $booking);
    }

    public function test_the_reports_are_the_ledger(): void
    {
        $me = (string) $this->agencyOwner->getKey();
        $april = $this->travelGroup($this->umrah, 'ওমরাহ এপ্রিল', '2027-04-10', '2027-04-24', 5);
        $a = $this->book(['plan' => ['kind' => 'months', 'first_paisa' => 5000000, 'times' => 2, 'from_on' => '2027-01-23']]);
        $b = $this->book(['group_id' => (string) $april->getKey(), 'counts' => [(string) $april->prices->first()->getKey() => 1], 'plan' => ['kind' => 'once', 'from_on' => '2027-02-01']]);
        $c = $this->book(['counts' => [(string) $this->child->getKey() => 1]]);
        $this->pay($a, 60000);
        $this->pay($b, 45000);
        $this->pay($c, 20000);
        Bookings::cancel($c, 'এবার আর যাবেন না', $me);
        // A package of the salon also stands on 2160; only lines of bookings are counted.
        $rows = DueList::byGroup($this->agency);
        $this->assertSame([['ওমরাহ মার্চ', 1, 2, 1, 29000000, 6000000, 23000000, 8000000], ['ওমরাহ এপ্রিল', 1, 1, 0, 14500000, 4500000, 10000000, 4500000]], array_map(fn ($r) => [$r['group']->name, $r['bookings'], $r['people'], $r['cancelled'], $r['total'], $r['paid'], $r['left'], $r['held']], $rows));
        $this->assertSame(DueList::heldInBooks($this->agency), array_sum(array_column($rows, 'held')));
        $this->assertEquals(-DueList::heldInBooks($this->agency) / 100, $this->ledger('2160'));
        $this->assertSame(['late' => 0, '2026-12' => 0, '2027-01' => 11000000, '2027-02' => 22000000], array_slice(array_column(DueList::byMonth($this->agency), 'paisa', 'month'), 0, 4));
        $this->assertSame(33000000, array_sum(array_column(DueList::byMonth($this->agency), 'paisa')));

        // Many bookings, the same few queries.
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            DueList::open($this->agency);
            DueList::byGroup($this->agency);

            return count(DB::getQueryLog());
        };
        $few = $count();
        $this->book(['counts' => [(string) $this->child->getKey() => 1]]);
        $this->book(['counts' => [(string) $this->child->getKey() => 1]]);
        $this->assertSame($few, $count());
    }

    public function test_discount_within_the_right_of_the_person(): void
    {
        $this->assertSame(28000000, $this->book(['discount_paisa' => 1000000])->total_paisa);
        $this->refused('discount_whole', fn () => $this->book(['discount_paisa' => 29000001]));
        $staff = $this->asAgencyStaff('data_entry');
        $make = fn (int $taka) => Bookings::make($this->agency, ['group_id' => (string) $this->group->getKey(), 'party_id' => (string) $this->rahim->getKey(), 'counts' => [(string) $this->adult->getKey() => 1], 'discount_paisa' => $taka * 100, 'plan' => ['kind' => 'once'], 'key' => (string) Str::uuid()], (string) $staff->getKey());

        try {
            $make(100000);
            $this->fail('too much');
        } catch (SalesException $e) {
            $this->assertSame('discount_over_limit', $e->reason);
        }
    }

    /** Batch 28: the same sum off a few people is more of the price than off many; whoever may not give so much may not leave it so either. */
    public function test_people_taken_out_do_not_make_a_small_discount_a_great_one(): void
    {
        $staff = $this->asAgencyStaff('data_entry');
        $booking = $this->book(['counts' => [(string) $this->adult->getKey() => 3], 'discount_paisa' => 1000000]);
        $out = array_fill_keys($booking->lines()->orderBy('sort')->limit(2)->pluck('id')->map(fn ($id) => (string) $id)->all(), ['out' => true]);
        $change = function (array $data, string $by) use ($booking) {
            Bookings::change($booking, $data, Bookings::draft($booking->fresh(), $data)['seen'], $by);

            return $booking->fresh();
        };

        try {
            $change(['lines' => $out], (string) $staff->getKey());
            $this->fail('10,000 of 435,000 is not 10,000 of 145,000.');
        } catch (SalesException $e) {
            $this->assertSame('discount_over_limit', $e->reason);
        }

        // A smaller sum goes; so does more people with the same sum; and the owner may give what he likes.
        $this->assertSame(14250000, (int) $change(['lines' => $out, 'discount_paisa' => 250000], (string) $staff->getKey())->total_paisa);
        $this->assertSame(28750000, (int) $change(['counts' => [(string) $this->adult->getKey() => 1]], (string) $staff->getKey())->total_paisa);
        $this->assertSame(9500000, (int) $change(['lines' => [(string) $booking->lines()->first()->getKey() => ['out' => true]], 'discount_paisa' => 5000000], (string) $this->agencyOwner->getKey())->total_paisa);
    }

    public function test_a_traveller_only_once_in_a_group(): void
    {
        $me = (string) $this->agencyOwner->getKey();
        $a = $this->book();
        [$one, $two] = $a->lines()->get()->all();
        Bookings::name($a, [(string) $one->getKey() => ['traveller_id' => (string) $this->fatema->getKey()], (string) $two->getKey() => ['name' => 'ছোট ভাই']], $me);
        $this->assertSame(['ফাতেমা বেগম', 'ছোট ভাই'], $a->lines()->with('traveller')->get()->map->who()->all());
        $this->refused('traveller_twice', fn () => Bookings::name($a, [(string) $two->getKey() => ['traveller_id' => (string) $this->fatema->getKey()]], $me));
        $b = $this->book(['counts' => [(string) $this->adult->getKey() => 1]]);
        $line = (string) $b->lines()->sole()->getKey();
        $this->refused('traveller_twice', fn () => Bookings::name($b, [$line => ['traveller_id' => (string) $this->fatema->getKey()]], $me));
        $this->refused('traveller', fn () => Bookings::name($b, [$line => ['traveller_id' => (string) Str::uuid()]], $me));
        Bookings::cancel($a, 'এবার আর যাবেন না', $me);
        Bookings::name($b, [$line => ['traveller_id' => (string) $this->fatema->getKey()]], $me);
        $this->assertTrue($b->lines()->sole()->traveller->is($this->fatema));
        // No name of a traveller in the change log.
        $this->assertStringNotContainsString('ফাতেমা', AuditLog::query()->where('event', 'like', 'service.travel.booking%')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }
}
