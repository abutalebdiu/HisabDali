<?php

namespace App\Modules\Drivers\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Document;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\DriverException;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Vehicles\Support\VehicleSettings;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M37.03 Who drives what: one driver per shift, nights over midnight, substitutes, changes, warnings, rights. 2026-12-22 is a Tuesday. Added by hand (batch 21). */
class DutyTest extends TestCase
{
    use RefreshDatabase, VehicleTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clockAt('2026-12-22 12:00');
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (DriverException $e) {
            $this->assertSame($reason, $e->reason, $e->userMessage());
            $this->assertStringNotContainsString('vehicle_duties.', $e->userMessage());

            return;
        }
        $this->fail('not refused: '.$reason);
    }

    private function form(Asset $vehicle, $driver, array $data = []): array
    {
        return array_replace(['asset_id' => $vehicle->id, 'driver_id' => $driver->id, 'shift' => 'full', 'from_on' => '2026-12-22'], $data);
    }

    public function test_a_duty_is_given_with_the_page(): void
    {
        [, $business] = $this->owner();
        $this->get(route('panel.vehicle_duties.index'))->assertOk()->assertSee(__('vehicle_duties.no_vehicles'));
        $this->get(route('panel.vehicle_duties.create'))->assertOk()->assertSee(__('vehicle_duties.no_vehicles'));
        [$cng, $rahim] = [$this->vehicle($business), $this->licensed($business)];
        $this->get(route('panel.vehicle_duties.create', ['driver_id' => $rahim->id, 'from_on' => 'x']))->assertOk();
        foreach (['shift' => 'noon', 'from_on' => '2035-01-01', 'to_on' => '2026-12-01', 'weekdays' => ['9'], 'starts_at' => '07:00'] as $field => $bad) {
            $this->post(route('panel.vehicle_duties.store'), $this->form($cng, $rahim, [$field => $bad]))->assertSessionHasErrors(['weekdays' => 'weekdays.0', 'starts_at' => 'ends_at'][$field] ?? $field);
        }
        $this->post(route('panel.vehicle_duties.store'), $this->form($cng, $rahim, ['shift' => 'day', 'starts_at' => '18:00', 'ends_at' => '06:00']))->assertSessionHasErrors('ends_at');
        $this->post(route('panel.vehicle_duties.store'), $this->form($cng, $rahim, ['shift' => 'night', 'weekdays' => ['6', '0', '2']]))->assertSessionHasNoErrors();
        $duty = VehicleDuty::query()->sole();
        $this->assertSame(['night', '18:00', '06:00', [0, 2, 6], '2026-12-22', null, false], [$duty->shift, $duty->clock('starts_at'), $duty->clock('ends_at'), $duty->weekdays, $duty->from_on->toDateString(), $duty->to_on, $duty->is_substitute]);
        // The same button twice.
        $this->post(route('panel.vehicle_duties.store'), $this->form($cng, $rahim, ['shift' => 'night', 'weekdays' => ['6', '0', '2']]))->assertSessionHasErrors('asset_id');
        $this->assertSame(1, VehicleDuty::query()->count());
        $this->assertSame([$cng->code.': রহিম মিয়া (night)'], $this->onDay($business, '2026-12-22'));
        $this->assertSame([], $this->onDay($business, '2026-12-23'));
        $this->get(route('panel.vehicle_duties.index'))->assertOk()->assertSee('রহিম মিয়া')->assertSee(__('vehicle_duties.nobody'))->assertSee('১৯-১২-২০২৬');
        $this->get(route('panel.vehicle_duties.index', ['from' => '2026-12-15']))->assertOk()->assertDontSee('রহিম মিয়া');
        $this->get(route('panel.vehicle_duties.list'))->assertOk()->assertSee('রহিম মিয়া');
        $this->get(route('panel.vehicle_duties.show', $duty))->assertOk()->assertSee('১৮:০০-০৬:০০');
        $this->get(route('panel.vehicles.index'))->assertOk()->assertSee('রহিম মিয়া');
        $this->get(route('panel.drivers.show', $rahim))->assertOk()->assertSee('ঢাকা থ ১১-২৩৪৫');
        // Seven ticks are every day.
        $this->assertNull($this->duty($this->vehicle($business, 'ঢাকা থ ১১-৫৫৫৫'), $this->licensed($business, 'সবদিন'), 'day', data: ['weekdays' => [0, 1, 2, 3, 4, 5, 6]])->weekdays);
    }

    public function test_one_driver_per_shift_and_one_vehicle_per_driver(): void
    {
        [, $business] = $this->owner();
        [$one, $two] = [$this->vehicle($business), $this->vehicle($business, 'ঢাকা থ ১১-৯৯৯৯')];
        [$rahim, $karim, $jamal] = [$this->licensed($business), $this->licensed($business, 'করিম'), $this->licensed($business, 'জামাল')];
        $this->duty($one, $rahim, 'day');
        $this->refused('clash_vehicle', fn () => $this->duty($one, $karim, 'day', '2026-12-22'));
        $this->refused('clash_vehicle', fn () => $this->duty($one, $karim, 'full', '2027-01-01'));
        $this->refused('clash_driver', fn () => $this->duty($two, $rahim, 'day', '2026-12-22'));
        $this->refused('clash_driver', fn () => $this->duty($two, $rahim, 'full', '2026-12-22', ['to_on' => '2026-12-22']));
        $this->duty($one, $karim, 'night');
        // By day on one vehicle, by night on another one: possible.
        $this->duty($two, $rahim, 'night');
        $this->assertCount(3, $this->onDay($business, '2026-12-22'));
        // Before the duty begins the vehicle is free.
        $this->duty($one, $jamal, 'full', '2026-11-01', ['to_on' => '2026-11-30']);
        $this->refused('before_joined', fn () => $this->duty($two, $jamal, 'day', '2025-11-01'));
        AssetRegister::changeStatus($two, Asset::SOLD, 'বিক্রি', '2026-12-22');
        $this->assertSame('2026-12-22', VehicleDuty::query()->where('asset_id', $two->id)->sole()->to_on->toDateString());
        $this->refused('vehicle', fn () => $this->duty($two, $jamal, 'day', '2026-12-23'));
        $this->assertSame(1, AuditLog::query()->where('event', 'transport.duty.ended')->count());
    }

    public function test_a_night_that_is_not_over_blocks_the_next_morning(): void
    {
        [, $business] = $this->owner();
        [$one, $two] = [$this->vehicle($business), $this->vehicle($business, 'ঢাকা থ ১১-৯৯৯৯')];
        [$rahim, $karim] = [$this->licensed($business), $this->licensed($business, 'করিম')];
        $this->duty($one, $rahim, 'night', '2026-12-01', ['to_on' => '2026-12-21', 'starts_at' => '20:00', 'ends_at' => '08:00']);
        // The vehicle comes back on the 22nd at 8, he too.
        $this->refused('clash_vehicle', fn () => $this->duty($one, $karim, 'day', '2026-12-22'));
        $this->refused('clash_driver', fn () => $this->duty($two, $rahim, 'day', '2026-12-22', ['starts_at' => '07:00', 'ends_at' => '17:00']));
        $this->duty($one, $karim, 'day', '2026-12-22', ['starts_at' => '08:00', 'ends_at' => '18:00']);
        $this->duty($two, $rahim, 'day', '2026-12-23');
        // The night of the 21st belongs to the 21st.
        $this->assertSame([$one->code.': রহিম মিয়া (night)'], $this->onDay($business, '2026-12-21'));
        $this->assertSame([$one->code.': করিম (day)'], $this->onDay($business, '2026-12-22'));
    }

    public function test_a_substitute_drives_and_the_regular_one_is_off(): void
    {
        [, $business] = $this->owner();
        [$one, $two] = [$this->vehicle($business), $this->vehicle($business, 'ঢাকা থ ১১-৯৯৯৯')];
        [$rahim, $karim, $jamal] = [$this->licensed($business), $this->licensed($business, 'করিম'), $this->licensed($business, 'জামাল')];
        $regular = $this->duty($one, $rahim, 'full', '2026-12-01', ['weekdays' => [0, 1, 2, 3, 4, 6]]);
        $this->duty($two, $jamal, 'full');
        $give = fn ($driver, string $from, string $to) => Duties::substitute($regular, (string) $driver->id, $from, $to, null, (string) $business->owner_id);
        $this->refused('same_driver', fn () => $give($rahim, '2026-12-22', '2026-12-23'));
        $this->refused('clash_driver', fn () => $give($jamal, '2026-12-22', '2026-12-23'));
        $this->refused('outside', fn () => $give($karim, '2026-11-30', '2026-12-23'));
        $this->refused('too_long', fn () => $give($karim, '2026-12-22', '2027-03-22'));
        $this->refused('no_day', fn () => $give($karim, '2026-12-25', '2026-12-25'));

        $this->post(route('panel.vehicle_duties.substitute', $regular), ['sub_driver_id' => $jamal->id, 'sub_from_on' => '2026-12-22', 'sub_to_on' => ''])->assertSessionHasErrors('sub_driver_id');
        $this->post(route('panel.vehicle_duties.substitute', $regular), ['sub_driver_id' => $karim->id, 'sub_from_on' => '২০২৬-১২-২৪', 'sub_to_on' => '2026-12-26', 'sub_note' => 'অসুস্থ'])->assertSessionHasNoErrors()->assertRedirect(route('panel.vehicle_duties.show', $regular));
        $sub = VehicleDuty::query()->where('is_substitute', true)->sole();
        $names = fn (string $day) => Duties::on((string) $business->id, $day)->where('asset_id', $one->id)->map(fn ($d) => $d->driver->displayName())->values()->all();
        $this->assertSame([['রহিম মিয়া'], ['করিম'], [], ['করিম'], ['রহিম মিয়া']], array_map($names, ['2026-12-23', '2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27']));
        $this->assertSame([1, 0, 1], array_map(fn ($d) => Duties::week((string) $business->id, '2026-12-19', '2026-12-26')[$d]->where('asset_id', $one->id)->count(), ['2026-12-24', '2026-12-25', '2026-12-26']));
        $this->get(route('panel.vehicle_duties.show', $regular))->assertOk()->assertSee('করিম');
        $this->get(route('panel.vehicle_duties.show', $sub))->assertOk()->assertSee(__('vehicle_duties.remove'))->assertDontSee(__('vehicle_duties.save_change'));

        // Two substitutes for one day, a substitute of a substitute.
        $this->refused('clash_vehicle', fn () => $give($this->licensed($business, 'চতুর্থ'), '2026-12-26', '2026-12-28'));
        $this->refused('substitute', fn () => Duties::substitute($sub, (string) $rahim->id, '2026-12-24', '2026-12-24', null, (string) $business->owner_id));
        $this->refused('substitute', fn () => Duties::change($sub, $this->form($one, $rahim), (string) $business->owner_id));

        // On his days off he may drive another vehicle; then the substitute cannot simply go.
        $three = $this->vehicle($business, 'ঢাকা থ ১১-৭৭৭৭');
        $other = $this->duty($three, $rahim, 'full', '2026-12-24', ['to_on' => '2026-12-24']);
        $this->refused('clash_driver', fn () => $this->duty($three, $rahim, 'day', '2026-12-26', ['to_on' => '2026-12-27']));
        $this->from(route('panel.vehicle_duties.show', $sub))->post(route('panel.vehicle_duties.end', $sub), ['day' => '2026-12-23'])->assertSessionHasErrors('day');
        $this->assertSame(['করিম'], $names('2026-12-24'));
        Duties::end($other, '2026-12-23');
        $this->post(route('panel.vehicle_duties.end', $sub), ['day' => '2026-12-23'])->assertSessionHasNoErrors()->assertRedirect(route('panel.vehicle_duties.index'));
        $this->assertSame(['রহিম মিয়া'], $names('2026-12-24'));
        $this->assertNull(VehicleDuty::query()->find($sub->id));
    }

    public function test_change_and_end_from_a_day_on(): void
    {
        [, $business] = $this->owner();
        [$one, $two] = [$this->vehicle($business), $this->vehicle($business, 'ঢাকা থ ১১-৯৯৯৯')];
        [$rahim, $karim] = [$this->licensed($business), $this->licensed($business, 'করিম')];
        $duty = $this->duty($one, $rahim);
        Duties::substitute($duty, (string) $karim->id, '2026-12-30', '2027-01-03', null, (string) $business->owner_id);
        Duties::substitute($duty, (string) $karim->id, '2027-01-10', '2027-01-11', null, (string) $business->owner_id);
        $this->put(route('panel.vehicle_duties.change', $duty), $this->form($two, $rahim, ['from_on' => '2027-01-01', 'shift' => 'day']))->assertSessionHasNoErrors();
        $new = VehicleDuty::query()->where('asset_id', $two->id)->sole();
        $this->assertSame(['2027-01-01', null, '2026-12-31'], [$new->from_on->toDateString(), $new->to_on, $duty->fresh()->to_on->toDateString()]);
        // The substitute ends with the old duty, the later one is gone.
        $this->assertSame([['2026-12-30', '2026-12-31']], VehicleDuty::query()->where('is_substitute', true)->get()->map(fn ($d) => [$d->from_on->toDateString(), $d->to_on->toDateString()])->all());
        $this->assertSame([$two->code.': রহিম মিয়া (day)'], $this->onDay($business, '2027-01-01'));

        // A change that is in somebody's way changes nothing at all.
        $third = $this->vehicle($business, 'ঢাকা থ ১১-৭৭৭৭');
        $this->duty($third, $karim, 'full', '2027-02-01');
        $this->put(route('panel.vehicle_duties.change', $new), $this->form($third, $rahim, ['from_on' => '2027-02-05']))->assertSessionHasErrors('asset_id');
        $this->assertNull($new->fresh()->to_on);
        // From before its first day the old row is replaced altogether.
        Duties::change($new, $this->form($two, $this->licensed($business, 'নতুন জন'), ['from_on' => '2026-12-25', 'to_on' => '2027-01-20']), (string) $business->owner_id);
        $this->assertNull(VehicleDuty::query()->find($new->id));
        $this->assertSame([[$one->code.': রহিম মিয়া (full)', $two->code.': নতুন জন (full)'], [$two->code.': নতুন জন (full)'], []], array_map(fn ($day) => $this->onDay($business, $day), ['2026-12-25', '2027-01-20', '2027-01-21']));

        $this->refused('over', fn () => Duties::end($duty->fresh(), '2027-01-15'));
        $this->refused('over', fn () => Duties::change($duty->fresh(), $this->form($one, $rahim, ['from_on' => '2027-01-15']), (string) $business->owner_id));
        $this->post(route('panel.vehicle_duties.end', $duty), ['day' => '2026-12-22'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-22', $duty->fresh()->to_on->toDateString());
        $this->assertSame(0, VehicleDuty::query()->where('is_substitute', true)->count());
        $this->get(route('panel.vehicle_duties.list', ['past' => 1]))->assertOk();
    }

    public function test_warnings_and_the_rule_that_refuses(): void
    {
        [, $business] = $this->owner();
        $cng = $this->vehicle($business);
        (new Document)->forceFill(['business_id' => $business->id, 'documentable_type' => 'asset', 'documentable_id' => $cng->id, 'kind' => 'fitness', 'expires_on' => '2026-12-24', 'file_path' => 'x', 'mime' => 'application/pdf'])->save();
        $over = $this->driver($business, 'মেয়াদ শেষ', ['licence_ends_on' => '2026-12-20', 'licence_class' => 'light']);
        $none = $this->driver($business, 'লাইসেন্স নেই');
        $this->assertSame([], Duties::warnings($cng, $this->licensed($business), '2026-12-24'));
        $this->assertSame([], Duties::warnings($cng, null, '2026-12-24'));
        $this->assertSame([__('vehicle_duties.warn.fitness_over', ['name' => 'সিএনজি ঢাকা থ ১১-২৩৪৫', 'day' => '২৪-১২-২০২৬'])], Duties::warnings($cng, null, '2026-12-25'));
        $this->assertCount(2, Duties::warnings($cng, $over, '2026-12-25'));
        $this->assertSame([__('vehicle_duties.warn.licence_none', ['name' => 'লাইসেন্স নেই'])], Duties::warnings($cng, $none, '2026-12-22'));
        $this->assertSame([], Duties::warnings($this->vehicle($business, null, 'easybike', ['name' => 'ইজিবাইক ১']), $none, '2026-12-22'));

        // Only said, the vehicle is given.
        $this->followingRedirects()->post(route('panel.vehicle_duties.store'), $this->form($cng, $over))->assertOk()->assertSee('২০-১২-২০২৬');
        $this->get(route('panel.vehicle_duties.index'))->assertOk()->assertSee(__('vehicle_duties.warnings'));
        Duties::end(VehicleDuty::query()->sole(), '2026-12-21');
        VehicleSettings::save($business, ['refuse_over' => 1]);
        $this->refused('papers', fn () => $this->duty($cng, $over, 'full', '2026-12-22'));
        $this->duty($cng, $this->licensed($business, 'ঠিক আছে'), 'full', '2026-12-22');
    }

    public function test_rights_and_another_business(): void
    {
        [, $business] = $this->owner();
        [$cng, $rahim] = [$this->vehicle($business), $this->licensed($business)];
        $duty = $this->duty($cng, $rahim);
        $this->signInStaff($business, 'data_entry');
        $this->get(route('panel.vehicle_duties.index'))->assertOk()->assertDontSee(route('panel.vehicle_duties.create'));
        $this->get(route('panel.vehicle_duties.show', $duty))->assertOk()->assertDontSee(__('vehicle_duties.save_end'));
        $this->get(route('panel.vehicle_duties.create'))->assertForbidden();
        $this->post(route('panel.vehicle_duties.store'), $this->form($cng, $rahim))->assertForbidden();
        $this->put(route('panel.vehicle_duties.change', $duty), $this->form($cng, $rahim))->assertForbidden();
        $this->post(route('panel.vehicle_duties.end', $duty), ['day' => '2026-12-22'])->assertForbidden();
        $this->post(route('panel.vehicle_duties.substitute', $duty), [])->assertForbidden();

        [, $other] = $this->owner();
        [$mine, $my] = [$this->vehicle($other), $this->licensed($other, 'আমার')];
        $this->get(route('panel.vehicle_duties.show', $duty))->assertNotFound();
        $this->post(route('panel.vehicle_duties.end', $duty), ['day' => '2026-12-22'])->assertNotFound();
        $this->post(route('panel.vehicle_duties.store'), $this->form($cng, $my))->assertSessionHasErrors('asset_id');
        $this->post(route('panel.vehicle_duties.store'), $this->form($mine, $rahim))->assertSessionHasErrors('driver_id');
        $this->assertSame([], $this->onDay($other, '2026-12-22'));
        $this->assertSame(0, VehicleDuty::query()->count());
    }

    public function test_the_demo_seeder_runs_twice(): void
    {
        $user = \App\Models\User::factory()->create(['mobile' => '+8801711000001']);
        $seeder = new \App\Modules\Vehicles\Database\Seeders\TransportDemoSeeder;
        $seeder->run();
        $seeder->run();
        $business = $seeder::business();
        $this->assertSame((string) $user->id, (string) $business->owner_id);
        $count = fn (string $table) => \Illuminate\Support\Facades\DB::table($table)->where('business_id', $business->id)->count();
        $this->assertSame([6, 6, 7], [$count('vehicle_details'), $count('drivers'), $count('vehicle_duties')]);
        $this->assertGreaterThan(12, $count('documents'));
    }
}
