<?php

namespace App\Modules\FuelLogs\Tests;

use App\Models\Asset;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Support\Fills;
use App\Modules\FuelLogs\Support\FuelNews;
use App\Modules\FuelLogs\Support\FuelSettings;
use App\Modules\FuelLogs\Support\FuelSheets;
use App\Modules\FuelLogs\Support\FuelWatch;
use App\Modules\FuelLogs\Support\Rounds;
use App\Modules\FuelLogs\Support\Tanks;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M40.02 Km a litre from full tank to full tank, averages, and what is worth comparing. Added by hand (batch 25). */
class MileageTest extends TestCase
{
    use FuelSetup;
    use RefreshDatabase;

    /** @return list<array<string, mixed>> */
    private function rounds(?Asset $vehicle = null, string $from = '2026-12-01'): array
    {
        return Rounds::of(Rounds::fills([(string) ($vehicle ?? $this->cng)->id], $from));
    }

    /** "km/litres" of every round. @return list<string> */
    private function told(): array
    {
        return array_map(fn (array $r) => $r['km'].'/'.$r['qty'].($r['mixed'] ? ' mixed' : ''), $this->rounds());
    }

    /** @return list<string> keys of what is unusual about a fill */
    private function about(FuelFill $fill): array
    {
        $fills = Rounds::fills([(string) $fill->asset_id], '2026-12-01');

        return array_column(FuelWatch::of($this->business, $fills, Rounds::of($fills))[(string) $fill->id] ?? [], 'key');
    }

    public function test_a_round_is_from_full_to_full_with_the_part_fills_between(): void
    {
        $this->fill('2026-12-01 09:00', 30, 10000);
        $this->fill('2026-12-03 09:00', 10, 10150, ['is_full' => false]);
        $this->assertSame([], $this->told());
        $this->fill('2026-12-05 09:00', 20, 10300);
        $this->assertSame(['300/30'], $this->told());
        // Full, but nobody read the meter: the round goes on to the next one that has it.
        $this->fill('2026-12-07 09:00', 15, null);
        $this->fill('2026-12-09 09:00', 25, 10700);
        $this->assertSame(['300/30', '400/40'], $this->told());
        $this->assertSame([10.0, 300000, 10.0], [$this->rounds()[0]['per'], $this->rounds()[0]['paisa'], Rounds::average($this->rounds())]);
        // One in the middle taken back: what went in counts no more.
        Fills::undo(FuelFill::query()->where('is_full', false)->sole(), 'ভুল লেখা হয়েছে এখানে', (string) $this->user->id);
        $this->assertSame(['300/20', '400/40'], $this->told());
    }

    public function test_a_gap_and_another_fuel_give_no_figure(): void
    {
        $this->fill('2026-12-01 09:00', 30, 10000);
        $this->fill('2026-12-05 09:00', 20, 10500, ['missed_before' => true]);
        $this->assertSame([], $this->told());
        $this->fill('2026-12-06 09:00', 5, 10550, ['kind' => 'cng']);
        $this->fill('2026-12-08 09:00', 20, 10700);
        $this->assertSame(['200/20 mixed'], $this->told());
        $this->assertNull(Rounds::average($this->rounds()));
        // Octane goes into the tank of petrol.
        $bike = $this->vehicle($this->business, 'ঢাকা হ ১১-১১১১', 'motorcycle');
        $this->fill('2026-12-01 09:00', 8, 1000, ['kind' => 'petrol'], $bike);
        $this->fill('2026-12-05 09:00', 6, 1240, ['kind' => 'octane'], $bike);
        $this->assertSame([40.0, false], [$this->rounds($bike)[0]['per'], $this->rounds($bike)[0]['mixed']]);
    }

    public function test_the_usual_figure_is_the_middle_of_the_last_and_one_much_worse_is_told(): void
    {
        $km = 10000;
        $this->fill('2026-12-01 09:00', 20, $km);

        // 10, 11, 9: the middle is 10.
        foreach ([200, 220, 180] as $i => $run) {
            $this->assertSame([], $this->about($this->fill('2026-12-0'.($i + 2).' 09:00', 20, $km += $run)));
        }

        // 12% less once is nothing, twice in a row it is.
        $this->assertSame([], $this->about($this->fill('2026-12-06 09:00', 20, $km += 176)));
        $this->assertSame(['low_twice'], $this->about($this->fill('2026-12-07 09:00', 20, $km += 164)));
        $bad = $this->fill('2026-12-08 09:00', 20, $km += 120);
        $this->assertSame(['low'], $this->about($bad));
        $this->get(route('panel.fuel_logs.show', $bad))->assertOk()->assertSee('এবার চলেছে ৬ কিমি/লিটার, সাধারণত চলে ৯ কিমি/লিটার। ৩৩% কম।')->assertSee('মিলিয়ে দেখুন');
        // With a figure set by the owner that one counts.
        Tanks::save($this->cng, ['diesel' => ['size' => '40', 'expected' => '7']], (string) $this->user->id);
        $this->assertSame([], $this->about($bad));
        FuelSettings::save($this->business, ['warn_percent' => 10]);
        $this->assertSame(['low_set'], $this->about($bad));
    }

    public function test_more_than_the_tank_two_within_the_hour_and_a_meter_that_stands(): void
    {
        Tanks::save($this->cng, ['diesel' => ['size' => '40', 'expected' => null]], (string) $this->user->id);
        $this->assertSame([], $this->about($this->fill('2026-12-10 09:00', 42, 10000)));
        $this->assertSame(['over_tank', 'close'], $this->about($this->fill('2026-12-10 09:30', 42.5, 10010)));
        $this->assertSame(['stands'], $this->about($this->fill('2026-12-12 09:00', 10, 10010)));
        // Gas and octane at one stop are two tanks.
        $this->assertSame([], $this->about($this->fill('2026-12-14 09:00', 5, 10200, ['kind' => 'cng'])));
        $this->assertSame([], $this->about($this->fill('2026-12-14 09:10', 5, 10200, ['kind' => 'octane'])));
        $this->assertSame(['stands'], $this->about($this->fill('2026-12-14 19:00', 5, 10200, ['kind' => 'lpg'])));
    }

    public function test_the_notice_comes_once_a_day_after_its_hour_and_each_fill_once(): void
    {
        $told = fn () => Notification::query()->where('type', 'fuel.unusual')->where('channel', Notification::IN_APP)->count();
        $this->fill('2026-12-21 09:00', 10, 10000);
        $this->fill('2026-12-21 09:30', 10, 10010);
        $this->assertSame([0, 0], [FuelNews::run(), $told()]);
        $this->clockAt('2026-12-22 20:12');
        $this->assertSame([1, 1], [FuelNews::run(), $told()]);
        $this->assertStringContainsString('২৩৪৫', (string) Notification::query()->where('type', 'fuel.unusual')->first()->body);
        // Another one the same evening waits for the next day.
        $this->fill('2026-12-22 19:00', 10, 10100);
        $this->fill('2026-12-22 19:20', 10, 10110);
        $this->clockAt('2026-12-22 21:12');
        $this->assertSame(0, FuelNews::run());
        $this->clockAt('2026-12-23 20:12');
        $this->assertSame([1, 2], [FuelNews::run(), $told()]);
        $this->clockAt('2026-12-24 20:12');
        $this->assertSame(0, FuelNews::run());
        // Looked at, or switched off: nothing.
        $two = $this->fill('2026-12-24 19:00', 10, 10200);
        $two = $this->fill('2026-12-24 19:10', 10, 10201);
        $this->post(route('panel.fuel_logs.checked', $two))->assertSessionHas('success');
        $this->assertSame(0, FuelNews::run());
        $this->fill('2026-12-24 19:20', 10, 10202);
        FuelSettings::save($this->business, ['notice' => 0]);
        $this->assertSame(0, FuelNews::run());
    }

    public function test_month_drivers_and_pumps_add_up(): void
    {
        [$rahim, $karim] = [$this->driver($this->business), $this->driver($this->business, 'করিম')];
        $by = fn ($driver, array $more = []) => ['driver_id' => (string) $driver->id] + $more;
        $this->fill('2026-11-28 09:00', 30, 10000, $by($rahim));
        $this->fill('2026-12-05 09:00', 20, 10200, $by($rahim, ['pump_name' => 'মেঘনা পাম্প']));
        $this->fill('2026-12-10 09:00', 20, 10360, $by($rahim, ['paid_by' => 'road', 'pump_name' => 'মেঘনা  পাম্প।']));
        // From here on two drivers had a part in it.
        $this->fill('2026-12-15 09:00', 10, 10440, $by($karim, ['paid_by' => 'driver', 'rate' => 11000]));
        ['rows' => $rows, 'sums' => $sums] = FuelSheets::month($this->business, '2026-12-01', '2026-12-31');
        $this->assertSame([3, 510000, 200000, 110000, 200000, ['litre' => 50.0]], [$sums['count'], $sums['paisa'], $sums['booked'], $sums['driver'], $sums['open'], $sums['qty']]);
        $this->assertSame([['diesel' => 8.8], 440.0, 510000, 1159], [array_map(fn ($p) => round($p, 2), $rows[0]['per']), $rows[0]['per_km']['km'], $rows[0]['per_km']['paisa'], $rows[0]['per_km']['per_km']]);
        $drivers = collect(FuelSheets::drivers($this->business, '2026-12-01', '2026-12-31'))->keyBy(fn ($r) => $r['driver']->displayName());
        $this->assertSame([2, 9.0, 360.0, 1, null], [$drivers['রহিম মিয়া']['count'], $drivers['রহিম মিয়া']['per'], $drivers['রহিম মিয়া']['km'], $drivers['করিম']['count'], $drivers['করিম']['per']]);
        $pumps = collect(FuelSheets::pumps($this->business, '2026-12-01', '2026-12-31'));
        // One pump, however its name was typed; the one without a name is last.
        $this->assertSame([[2, 400000], [1, 110000]], $pumps->map(fn ($p) => [$p['count'], $p['paisa']])->all());
        $this->assertNull($pumps->last()['key']);
    }
}
