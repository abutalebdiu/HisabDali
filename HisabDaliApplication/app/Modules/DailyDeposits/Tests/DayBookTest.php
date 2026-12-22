<?php

namespace App\Modules\DailyDeposits\Tests;

use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\Billing\Models\BusinessSubscription;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Billing\Support\Subscriptions;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Support\DailyException;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\Targets;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M38.01 The due of a day: once, for who drove, gone when the vehicle stood, never on a closed or old day. Added by hand (batch 21). */
class DayBookTest extends TestCase
{
    use DailyTestSetup, RefreshDatabase;

    public function test_the_due_is_posted_once_for_the_driver_and_the_vehicle(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $this->assertSame([70000, -70000, 1], [$this->owes($business, $driver), $this->book($business, '4950', $duty->vehicle), $this->dues($business)]);

        // The job, the page, and the job again.
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('৳৭০০.০০');
        $this->assertSame(['businesses' => 1, 'failed' => 0], DayBook::run());
        DayBook::run();
        $this->assertSame([70000, 1, 1], [$this->owes($business, $driver), $this->dues($business), DB::table('vouchers')->where('business_id', $business->id)->count()]);
        $this->get(route('panel.vouchers.show', $this->row($business)->due_voucher_id))->assertOk()->assertSee('চালকের দিনের জমা (পাওনা)');
        $this->assertSame('system', DB::table('vouchers')->where('business_id', $business->id)->value('origin'));
        $this->assertSame(ScheduleOccurrence::DONE, DB::table('schedule_occurrences')->where('business_id', $business->id)->where('due_on', self::DAY)->value('status'));

        // The next morning, two days after a night the server was off.
        $this->clockAt('2026-12-25 06:00');
        DayBook::run();
        $this->assertSame([210000, 1, 1], [$this->owes($business, $driver), $this->dues($business, '2026-12-24'), $this->dues($business, '2026-12-25')]);
    }

    public function test_nothing_is_due_without_a_duty_a_target_or_on_a_day_left_out(): void
    {
        $this->clockAt(self::DAY.' 09:00'); // a Wednesday
        [, $business] = $this->owner();
        $a = $this->driver($business, 'রহিম');
        $b = $this->driver($business, 'করিম');
        $noTarget = $this->duty($business, $this->vehicle($business, 'ঢাকা থ ১১-১১১১'), $a);
        $free = $this->duty($business, $this->vehicle($business, 'ঢাকা থ ১১-২২২২'), $b);
        $this->target($business, $free, 500, self::DAY, ['weekdays' => ['sat', 'thu']]);
        $this->openDay($business);
        $this->assertSame([DailyDay::NONE, DailyDay::FREE], [$this->row($business, self::DAY, $a)->mode, $this->row($business, self::DAY, $b)->mode]);
        $this->assertSame(0, $this->dues($business));
        $this->clockAt('2026-12-24 09:00');
        $this->openDay($business, '2026-12-24');
        $this->assertSame([0, 50000], [$this->owes($business, $a), $this->owes($business, $b)]);

        // A target written later for a day that has begun.
        $this->target($business, $noTarget, 600, self::DAY);
        $this->assertSame(120000, $this->owes($business, $a));
    }

    public function test_did_not_run_half_a_day_and_back(): void
    {
        [$user, $business, $driver] = $this->ready();
        $row = $this->row($business);
        $id = (string) $row->id;
        $other = ['rows' => [$id => ['reason' => 'repair', 'note' => 'ক্লাচ', 'amount' => '৩০০', 'key' => 'x']]];

        $this->post(route('panel.daily_deposits.stood', $row), ['rows' => [$id => ['reason' => '']]])->assertSessionHasErrors("rows.{$id}.day");
        $this->post(route('panel.daily_deposits.stood', $row), $other)->assertSessionHasNoErrors()->assertSessionHasInput('rows', [$id => ['amount' => '৩০০', 'key' => 'x']]);
        $this->assertSame([0, 0, DailyDay::STOOD], [$this->owes($business, $driver), $this->dues($business), $row->fresh()->state]);
        $occurrence = DB::table('schedule_occurrences')->where('business_id', $business->id)->where('due_on', self::DAY)->first();
        $this->assertSame([ScheduleOccurrence::SKIPPED, 'গাড়ি মেরামতে: ক্লাচ'], [$occurrence->status, $occurrence->skip_reason]);
        // The job does not bring it back, a changed target neither.
        DayBook::run();
        $this->target($business, $this->dutyOf($business), 800);
        $this->assertSame(0, $this->owes($business, $driver));
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('গাড়ি মেরামতে')->assertSee('ক্লাচ');

        $this->post(route('panel.daily_deposits.change', $row), ['rows' => [$id => ['due' => '৩৫০']]])->assertSessionHasNoErrors();
        $this->assertSame([35000, DailyDay::RAN, true], [$this->owes($business, $driver), $row->fresh()->state, $row->fresh()->by_hand]);
        $this->post(route('panel.daily_deposits.change', $row), ['rows' => [$id => ['due' => '৪০০']]])->assertSessionHasNoErrors();
        DayBook::run();
        $this->assertSame([40000, 1], [$this->owes($business, $driver), $this->dues($business)]);
        $this->post(route('panel.daily_deposits.change', $row), ['rows' => [$id => ['due' => 'ab']]])->assertSessionHasErrors("rows.{$id}.day");

        $this->post(route('panel.daily_deposits.again', $row))->assertSessionHasNoErrors();
        $this->assertSame([80000, 1, false], [$this->owes($business, $driver), $this->dues($business), $row->fresh()->by_hand]);
        $this->assertSame(0, (int) $this->book($business, '1010'));
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'event' => 'transport.collection.day.stood', 'actor_user_id' => $user->id]);
    }

    public function test_a_substitute_owes_the_day_even_when_it_was_posted_already(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $sub = $this->driver($business, 'বদলি');
        Duties::substitute($duty, (string) $sub->id, self::DAY, '2026-12-24', null, (string) $business->owner_id);
        $this->openDay($business);
        $this->assertSame([0, 70000, 1], [$this->owes($business, $driver), $this->owes($business, $sub), $this->dues($business)]);
        $this->assertSame(-70000, $this->book($business, '4950', $duty->vehicle));
        $this->clockAt('2026-12-25 07:00');
        DayBook::run();
        $this->assertSame([70000, 140000], [$this->owes($business, $driver), $this->owes($business, $sub)]);
    }

    public function test_a_substitute_after_the_first_driver_paid_changes_nothing(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $this->pay($this->row($business), '700');
        Duties::substitute($duty, (string) $this->driver($business, 'বদলি')->id, self::DAY, self::DAY, null, (string) $business->owner_id);
        $this->openDay($business);
        $this->assertSame([0, (string) $driver->party_id, 1], [$this->owes($business, $driver), (string) $this->row($business)->party_id, $this->dues($business)]);
    }

    public function test_a_duty_that_is_gone_takes_its_due_away_and_a_new_shift_is_not_due_twice(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        Duties::end($duty, '2026-12-22');
        $this->openDay($business);
        $this->assertSame([0, 0, DailyDay::DROPPED], [$this->owes($business, $driver), $this->dues($business), DailyDay::query()->sole()->state]);

        // Back again: the same row lives once more.
        $again = $this->duty($business, $duty->vehicle, $driver, ['from_on' => self::DAY]);
        $this->openDay($business);
        $this->assertSame([70000, 1, 1], [$this->owes($business, $driver), $this->dues($business), DailyDay::query()->count()]);

        // Money came in for the whole day; then the duty is made a day shift.
        $this->pay($this->row($business), '700');
        Duties::end($again->fresh(), '2026-12-22');
        $this->target($business, $this->duty($business, $duty->vehicle, $driver, ['shift' => 'day', 'from_on' => self::DAY]), 400);
        $this->openDay($business);
        $this->assertSame([0, 1, 'full'], [$this->owes($business, $driver), $this->dues($business), $this->row($business)->shift]);
    }

    public function test_closed_and_old_days_do_not_move(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $this->clockAt('2026-12-26 09:00');
        DayBook::run();
        $this->assertSame(280000, $this->owes($business, $driver));
        $row = $this->row($business, '2026-12-24');
        $business->forceFill(['lock_date' => '2026-12-24'])->save();
        $this->openBusinessAs($business->owner, $business->fresh());

        foreach (['stood', 'change', 'again'] as $do) {
            $this->post(route('panel.daily_deposits.'.$do, $row), ['rows' => [(string) $row->id => ['reason' => 'sick', 'due' => '100']]])->assertSessionHasErrors("rows.{$row->id}.day");
        }

        $this->post(route('panel.daily_deposits.store'), $this->typed($row, '100'))->assertSessionHasErrors('rows');
        $this->get(route('panel.daily_deposits.index', ['day' => '2026-12-24']))->assertOk()->assertSee('পর্যন্ত হিসাব বন্ধ')->assertDontSee('id="amount-', false);
        Duties::end($duty->fresh(), '2026-12-23');
        DayBook::run();
        // The closed days keep their due, the open ones lose it.
        $this->assertSame([140000, 1, 0], [$this->owes($business, $driver), $this->dues($business, '2026-12-24'), $this->dues($business, '2026-12-25')]);

        try {
            $this->target($business->fresh(), $duty, 900, '2026-12-24');
            $this->fail('a target in closed days');
        } catch (DailyException $e) {
            $this->assertSame(['locked', 'from'], [$e->reason, $e->field]);
        }

        // Longer ago than the days allowed: only looked at.
        $business->forceFill(['lock_date' => null])->save();
        $this->clockAt('2027-01-20 09:00');
        $this->openDay($business, '2026-12-25');
        $this->assertSame(0, $this->dues($business, '2026-12-25'));
        $this->get(route('panel.daily_deposits.index', ['day' => '2026-12-25']))->assertOk()->assertSee('শুধু শেষ ৭ দিনের');
    }

    public function test_a_due_reversed_on_the_page_of_the_voucher_stays_reversed(): void
    {
        [, $business, $driver] = $this->ready();
        Vouchers::reverse($this->row($business)->dueVoucher, 'মালিক নিজে বাতিল করেছেন');
        DayBook::run();
        $this->assertSame([0, 0], [$this->owes($business, $driver), $this->dues($business)]);
        $this->post(route('panel.daily_deposits.again', $this->row($business)))->assertSessionHasNoErrors();
        $this->assertSame(70000, $this->owes($business, $driver));
    }

    public function test_the_job_leaves_out_businesses_without_the_module_and_suspended_ones(): void
    {
        [, $business, $driver] = $this->ready();
        $this->clockAt('2026-12-24 06:00');
        DB::table('business_modules')->where('business_id', $business->id)->where('module', 'M38')->update(['enabled' => false]);
        $this->assertSame(0, DayBook::run()['businesses']);
        DB::table('business_modules')->where('business_id', $business->id)->where('module', 'M38')->update(['enabled' => true]);
        $business->forceFill(['status' => 'suspended'])->save();
        $this->assertSame(0, DayBook::run()['businesses']);
        $this->assertSame(70000, $this->owes($business, $driver));
    }

    /** No new entries while the fee is long overdue (M32.06); the open days follow once it is paid. */
    public function test_a_limited_business_gets_no_new_dues(): void
    {
        [, $business, $driver] = $this->ready();
        FeeSettings::fake(['enabled' => true, 'trial_days' => 30, 'grace_days' => 7]);
        Subscriptions::flush();
        $row = Subscriptions::createFor($business);
        $row->forceFill(['status' => BusinessSubscription::LIMITED])->save();
        Subscriptions::flush();
        $this->clockAt('2026-12-24 06:00');
        DayBook::run();
        $this->assertSame(70000, $this->owes($business, $driver));

        $row->forceFill(['status' => BusinessSubscription::ACTIVE])->save();
        Subscriptions::flush();
        DayBook::run();
        $this->assertSame(140000, $this->owes($business, $driver));
        FeeSettings::flush();
        Subscriptions::flush();
    }

    public function test_targets_are_quiet_schedules_with_a_history(): void
    {
        [, $business, , $duty] = $this->ready();
        $this->target($business, $duty, 800, '2026-12-25');
        $this->target($business, $duty, 900, '2026-12-28');
        $all = Targets::query((string) $business->id)->orderBy('starts_on')->get();
        $this->assertSame([['2026-12-23', '2026-12-24', 70000], ['2026-12-25', '2026-12-27', 80000], ['2026-12-28', null, 90000]], $all->map(fn (Schedule $s) => [$s->starts_on->toDateString(), $s->ends_on?->toDateString(), $s->amount_paisa])->all());
        // A new one in between ends the first and sets the later ones aside.
        $this->target($business, $duty, 750, '2026-12-24');
        $this->assertSame([['2026-12-23', 70000], ['2026-12-24', 75000]], Targets::query((string) $business->id)->orderBy('starts_on')->get()->map(fn (Schedule $s) => [$s->starts_on->toDateString(), $s->amount_paisa])->all());
        $this->assertSame(1, Schedule::query()->where('status', Schedule::CANCELLED)->where('starts_on', '2026-12-28')->count());
        $this->get(route('panel.tasks.index'))->assertOk()->assertDontSee('চালকের দৈনিক জমা');
    }

    private function dutyOf($business): VehicleDuty
    {
        return VehicleDuty::query()->where('business_id', $business->id)->firstOrFail();
    }
}
