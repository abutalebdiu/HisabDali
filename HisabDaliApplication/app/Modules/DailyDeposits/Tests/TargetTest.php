<?php

namespace App\Modules\DailyDeposits\Tests;

use App\Models\Schedule;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\Targets;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Duties;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M38.01 Targets on their pages: first amounts, one with weekdays, many at once, stopping; what a change does to days that have begun. Added by hand (batch 21). */
class TargetTest extends TestCase
{
    use DailyTestSetup, RefreshDatabase;

    /** Three CNGs and a truck with drivers, no targets. @return array{0: \App\Models\Business, 1: list<VehicleDuty>} */
    private function fleet(): array
    {
        $this->clockAt(self::DAY.' 09:00');
        [, $business] = $this->owner();
        $duties = [];

        foreach ([['রহিম', 'cng'], ['করিম', 'cng'], ['জব্বার', 'cng'], ['সালাম', 'truck']] as $i => [$name, $kind]) {
            $duties[] = $this->duty($business, $this->vehicle($business, 'ঢাকা থ ১১-১১১'.$i, $kind), $this->driver($business, $name));
        }

        return [$business, $duties];
    }

    /** @return list<int|null> taka by day of a driver's due */
    private function amounts(VehicleDuty $duty): array
    {
        return Targets::query((string) $duty->business_id)->where('asset_id', $duty->asset_id)->orderBy('starts_on')->pluck('amount_paisa')->map(fn ($p) => $p === null ? null : (int) $p / 100)->all();
    }

    public function test_first_amounts_in_one_go(): void
    {
        [$business, $d] = $this->fleet();
        $this->get(route('panel.daily_targets.index'))->assertOk()->assertSee('এদের জমার অঙ্ক লেখা হয়নি')->assertSee('রহিম');
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('৪ জনের জমার অঙ্ক এখনো লেখা হয়নি');
        $fixed = fn (string $amount) => ['mode' => 'fixed', 'amount' => $amount];
        $this->post(route('panel.daily_targets.store'), ['from' => '২০২৬-১২-২৩', 'rows' => [(string) $d[0]->id => $fixed('৭০০'), (string) $d[1]->id => $fixed('650.5'), (string) $d[2]->id => $fixed(''), (string) $d[3]->id => ['mode' => 'variable', 'amount' => '2000']]])->assertSessionHasNoErrors();
        $this->assertSame([[700], [650.5], [], [2000]], array_map(fn ($x) => $this->amounts($x), $d));
        $this->assertSame([-135050, 2], [$this->book($business, '4950'), $this->dues($business)]);
        $this->get(route('panel.daily_deposits.index'))->assertOk()->assertSee('সাধারণত ৳২,০০০.০০')->assertSee('১ জনের জমার অঙ্ক');
        // Nothing chosen, a negative one, a duty of somebody else.
        $this->post(route('panel.daily_targets.store'), ['from' => self::DAY, 'rows' => [(string) $d[2]->id => $fixed('')]])->assertSessionHasErrors('rows');
        $this->post(route('panel.daily_targets.store'), ['from' => self::DAY, 'rows' => [(string) $d[2]->id => $fixed('-5')]])->assertSessionHasErrors("rows.{$d[2]->id}.amount");
        $this->post(route('panel.daily_targets.store'), ['from' => '2026-12-01', 'rows' => [(string) $d[2]->id => $fixed('700')]])->assertSessionHasErrors('from');
        $this->owner();
        $this->post(route('panel.daily_targets.store'), ['from' => self::DAY, 'rows' => [(string) $d[2]->id => $fixed('700')]])->assertSessionHasErrors('rows');
        $this->assertSame([], $this->amounts($d[2]));
    }

    public function test_one_target_with_weekdays_changed_and_stopped(): void
    {
        [$business, $d] = $this->fleet();
        $this->get(route('panel.daily_targets.create', ['duty' => $d[0]->id]))->assertOk()->assertSee('রহিম');
        $this->get(route('panel.daily_targets.create', ['duty' => 'x']))->assertRedirect();
        $all = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'];
        $this->post(route('panel.daily_targets.store_one'), ['duty' => (string) $d[0]->id, 'mode' => 'fixed', 'amount' => '', 'weekdays' => $all, 'from' => self::DAY])->assertSessionHasErrors('amount');
        $this->post(route('panel.daily_targets.store_one'), ['duty' => (string) $d[0]->id, 'mode' => 'fixed', 'amount' => '৭০০', 'from' => self::DAY])->assertSessionHasErrors('weekdays');
        $this->post(route('panel.daily_targets.store_one'), ['duty' => (string) $d[0]->id, 'mode' => 'fixed', 'amount' => '৭০০', 'weekdays' => $all, 'from' => self::DAY])->assertSessionHasNoErrors();
        $target = Targets::query((string) $business->id)->sole();
        $this->assertSame($all, Targets::weekdays($target));
        // No date of the schedule on a Friday.
        $this->assertSame(0, DB::table('schedule_occurrences')->where('schedule_id', $target->id)->whereRaw('extract(dow from due_on) = 5')->count());

        $this->clockAt('2026-12-25 09:00'); // a Friday
        DayBook::run();
        $this->assertSame([DailyDay::FREE, 140000], [$this->row($business, '2026-12-25', $d[0]->driver)->mode, $this->owes($business, $d[0]->driver)]);

        // From yesterday on another amount: that day is corrected, the one before not.
        $this->put(route('panel.daily_targets.update', $target), ['mode' => 'fixed', 'amount' => '800', 'weekdays' => $all, 'from' => '2026-12-24'])->assertSessionHasNoErrors();
        $this->assertSame([150000, 1, 1], [$this->owes($business, $d[0]->driver), $this->dues($business, '2026-12-23'), $this->dues($business, '2026-12-24')]);
        $new = Targets::query((string) $business->id)->whereNull('ends_on')->sole();
        $this->get(route('panel.daily_targets.show', $new))->assertOk()->assertSee('৳৭০০.০০')->assertSee('৳৮০০.০০')->assertSee('শনিবার');

        $this->post(route('panel.daily_targets.stop', $new), ['stop_from' => 'x'])->assertSessionHasErrors('stop_from');
        $this->post(route('panel.daily_targets.stop', $new), ['stop_from' => '2026-12-26'])->assertSessionHasNoErrors();
        $this->post(route('panel.daily_targets.stop', $new), ['stop_from' => '2026-12-26'])->assertSessionHasErrors('from');
        $this->clockAt('2026-12-26 09:00');
        DayBook::run();
        $this->assertSame([150000, DailyDay::NONE], [$this->owes($business, $d[0]->driver), $this->row($business, '2026-12-26', $d[0]->driver)->mode]);
    }

    public function test_all_cngs_a_hundred_more_from_friday(): void
    {
        [$business, $d] = $this->fleet();

        foreach ([700, 600, null, 3000] as $i => $taka) {
            $this->target($business, $d[$i], $taka, self::DAY, ['mode' => $taka === null ? 'variable' : 'fixed']);
        }

        $this->get(route('panel.daily_targets.index', ['kind' => 'cng']))->assertOk()->assertSee('রহিম')->assertDontSee('সালাম');
        $this->post(route('panel.daily_targets.raise'), ['how' => 'more', 'by' => '১০০', 'from' => '2026-12-25', 'all' => 1, 'kind' => 'cng'])->assertSessionHasNoErrors();
        $this->assertSame([[700, 800], [600, 700], [null], [3000]], array_map(fn ($x) => $this->amounts($x), $d));
        $this->get(route('panel.daily_targets.index'))->assertOk()->assertSee('২৫-১২-২০২৬ থেকে ৳৮০০.০০');

        // On top of what is planned for that day, not of what the page shows.
        $one = Targets::on((string) $business->id, self::DAY)->firstWhere('asset_id', $d[0]->asset_id);
        $this->post(route('panel.daily_targets.raise'), ['how' => 'more', 'by' => '50', 'from' => '2026-12-26', 'targets' => [(string) $one->id]])->assertSessionHasNoErrors();
        $this->assertSame([700, 800, 850], $this->amounts($d[0]));
        $this->post(route('panel.daily_targets.raise'), ['how' => 'less', 'by' => '5000', 'from' => '2026-12-27', 'all' => 1])->assertSessionHasErrors('amount');
        $this->post(route('panel.daily_targets.raise'), ['how' => 'more', 'by' => '5', 'from' => '2026-12-27'])->assertSessionHasErrors('targets');
        $this->assertSame([[700, 800, 850], [600, 700]], [$this->amounts($d[0]), $this->amounts($d[1])]);

        // From today: the due of today follows, but not the day changed by hand.
        $this->post(route('panel.daily_deposits.change', $this->row($business, self::DAY, $d[1]->driver)), ['rows' => [(string) $this->row($business, self::DAY, $d[1]->driver)->id => ['due' => '300']]])->assertSessionHasNoErrors();
        $this->post(route('panel.daily_targets.raise'), ['how' => 'to', 'by' => '900', 'from' => self::DAY, 'all' => 1, 'kind' => 'cng'])->assertSessionHasNoErrors();
        $this->assertSame([90000, 30000, 0, 300000], array_map(fn ($x) => $this->owes($business, $x->driver), $d));
    }

    public function test_the_due_grows_after_part_was_paid_but_a_paid_day_keeps_its_kind(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $this->pay($this->row($business), '700');
        $this->target($business, $duty, 800);
        $this->assertSame([10000, 80000], [$this->owes($business, $driver), $this->row($business)->due()]);
        $this->target($business, $duty, null, self::DAY, ['mode' => 'variable']);
        $this->assertSame([DailyDay::FIXED, 10000], [$this->row($business)->mode, $this->owes($business, $driver)]);
    }

    public function test_a_new_driver_of_the_vehicle_is_offered_the_old_amount(): void
    {
        [, $business, $old, $duty] = $this->ready();
        Duties::end($duty, self::DAY);
        $new = $this->driver($business, 'নতুন চালক');
        $this->duty($business, $duty->vehicle, $new, ['from_on' => '2026-12-24']);
        $this->clockAt('2026-12-24 09:00');
        $this->get(route('panel.daily_targets.index'))->assertOk()->assertSee('নতুন চালক')->assertSee('এই গাড়ির আগের অঙ্ক: ৳৭০০.০০')->assertSee('এখন এই গাড়ি চালায় না');
        $this->openDay($business, '2026-12-24');
        $this->assertSame([70000, 0], [$this->owes($business, $old), $this->owes($business, $new)]);
        // Money before the amount is written stands as paid ahead, and meets the due when it is.
        $this->pay($this->row($business, '2026-12-24'), '500');
        $this->assertSame(-50000, $this->owes($business, $new));
        $this->target($business, VehicleDuty::query()->where('driver_id', $new->id)->sole(), 700, '2026-12-24');
        $this->assertSame(20000, $this->owes($business, $new));
    }

    public function test_the_same_target_twice_is_one(): void
    {
        [, $business, $driver, $duty] = $this->ready();
        $this->target($business, $duty, 700);
        $this->target($business, $duty, 700);
        $this->assertSame([1, 2, 70000, 1], [Targets::query((string) $business->id)->count(), Schedule::query()->where('status', Schedule::CANCELLED)->count(), $this->owes($business, $driver), $this->dues($business)]);
    }
}
