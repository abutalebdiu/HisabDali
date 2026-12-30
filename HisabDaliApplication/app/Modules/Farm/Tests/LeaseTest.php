<?php

namespace App\Modules\Farm\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Schedule;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Farm\Support\LeaseTerms;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M05.03 Lease terms: rent as a lease_due schedule (BR-M05.03-01),
 * period dates (BR-M05.03-02, the PL-002 sample), renewal
 * (BR-M05.03-03), return, and the end on an ownership change.
 * Written by hand, not run yet (no vendor/ in the build box).
 */
class LeaseTest extends TestCase
{
    use RefreshDatabase;

    private Party $karim;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Dhaka'));
        $this->seed(UnitSeeder::class);
        $this->seed(EntityTypeSeeder::class);
        $this->seed(AssetTypeSeeder::class);
        $this->signInOwner('farm');

        $this->karim = new Party(['name' => 'করিম মিয়া']);
        $this->karim->save();
        $this->karim->roles()->create(['role_key' => 'landlord']);
    }

    private function addLeased(array $rent = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.plots.store'), [
            'name' => 'পুকুর পাড়ের জমি',
            'ownership' => 'lease',
            'owner_party_id' => $this->karim->getKey(),
            'area_value' => '33',
            'area_unit' => 'decimal',
            'attributes' => ['lease_from' => '2026-07-01', 'lease_to' => '2027-06-30', 'rent_timing' => 'advance'],
            'rent' => array_replace(['amount' => '১২,০০০', 'freq' => 'yearly', 'next_due_on' => '2027-07-01', 'remind_before_days' => '7'], $rent),
        ]);
    }

    private function plot(): Asset
    {
        return Asset::withoutGlobalScope('business')->where('name', 'পুকুর পাড়ের জমি')->firstOrFail();
    }

    public function test_period_dates_follow_the_srs_samples(): void
    {
        $this->assertSame(['2026-07-01', '2027-07-01'], LeaseTerms::periodDates('2026-07-01', '2027-06-30', 'yearly', 'advance', '2026-12-09'));
        $this->assertSame(['2027-05-31', '2027-11-30', '2028-05-31', '2028-11-30'], LeaseTerms::periodDates('2026-12-01', '2028-11-30', 'half_yearly', 'in_arrears', '2026-12-09'));
        $this->assertSame(['2026-07-01'], LeaseTerms::periodDates('2026-07-01', '2027-06-30', 'whole_term', 'advance'));
        $this->assertSame('2027-07-01', LeaseTerms::defaultNext(['2026-07-01', '2027-07-01'], '2026-12-09'));
    }

    public function test_a_leased_plot_with_rent_gets_a_lease_due_schedule(): void
    {
        $this->addLeased()->assertSessionHasNoErrors()->assertRedirect();

        $schedule = LeaseTerms::current($this->plot());
        $this->assertNotNull($schedule);
        $this->assertSame('lease_due', $schedule->schedule_type);
        $this->assertSame(1200000, (int) $schedule->amount_paisa);
        $this->assertSame((string) $this->karim->getKey(), (string) $schedule->party_id);
        $this->assertSame('2027-07-01', $schedule->starts_on->toDateString());
        $this->assertSame('2027-07-01', $schedule->ends_on->toDateString());
        $this->assertSame(['freq' => 'yearly', 'interval' => 1], $schedule->rule);
        $this->assertTrue(AuditLog::query()->where('event', 'agri.farm.lease.created')->exists());
    }

    /** BN-61: a lease paid ahead asked once more on the day after it (batch 51). */
    public function test_rent_in_advance_is_not_asked_for_on_the_day_after_the_lease(): void
    {
        $days = fn () => DB::table('schedule_occurrences')->where('schedule_id', LeaseTerms::current($this->plot())->getKey())->orderBy('due_on')->pluck('due_on')->map(fn ($d) => substr((string) $d, 0, 10))->all();
        $this->travelTo('2027-05-20 10:00');
        $this->addLeased(['freq' => 'monthly', 'next_due_on' => '2027-05-01'])->assertSessionHasNoErrors();
        $schedule = LeaseTerms::current($this->plot());
        $this->assertSame(['2027-06-30', ['2027-05-01', '2027-06-01']], [$schedule->ends_on->toDateString(), $days()]);
        $this->assertStringNotContainsString('নবায়ন', $schedule->title);

        // One from before: the update takes just that day away.
        DB::table('schedules')->where('id', $schedule->getKey())->update(['ends_on' => '2027-07-01']);
        ScheduleEngine::generate($schedule->refresh());
        $this->assertSame(['2027-05-01', '2027-06-01', '2027-07-01'], $days());
        $update = require app_path('Modules/Farm/Database/Migrations/2027_01_26_102300_ask_no_rent_for_the_day_after_a_lease.php');
        $update->up();
        $update->up();
        $this->assertSame(['2027-06-30', ['2027-05-01', '2027-06-01']], [$schedule->refresh()->ends_on->toDateString(), $days()]);

        // Days a person settled stay, and so do those of a lease of ponds, which has days of its own.
        $old = $schedule->getAttribute('attributes');
        DB::table('schedules')->where('id', $schedule->getKey())->update(['ends_on' => '2027-07-01', 'attributes' => json_encode(['fish_lease_id' => (string) \Illuminate\Support\Str::uuid7()] + (array) $old)]);
        ScheduleEngine::generate($schedule->refresh());
        $update->up();
        $this->assertSame(['2027-07-01', 3], [$schedule->refresh()->ends_on->toDateString(), count($days())]);
        DB::table('schedules')->where('id', $schedule->getKey())->update(['attributes' => json_encode($old)]);
        DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->where('due_on', '2027-07-01')->update(['status' => 'done', 'done_on' => '2027-06-20']);
        $update->up();
        $this->assertSame(['2027-06-30', 3], [$schedule->refresh()->ends_on->toDateString(), count($days())]);
        DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->where('due_on', '2027-07-01')->delete();

        // Everything is paid: the next rent is one only if the lease goes on, and says so.
        $plot = $this->plot();
        $this->put(route('panel.plots.lease.update', $plot), ['rent_amount' => '1000', 'rent_freq' => 'monthly', 'next_due_on' => '2027-07-01', 'remind_before_days' => '7'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('নবায়ন হলে', LeaseTerms::current($plot)->title);
        $update->up();
        $this->assertSame('2027-07-01', LeaseTerms::current($plot)->ends_on->toDateString());
    }

    public function test_the_next_rent_must_be_a_period_date(): void
    {
        $this->addLeased(['next_due_on' => '2027-03-15'])->assertSessionHasErrors('rent.next_due_on');
        $this->assertSame(0, Asset::withoutGlobalScope('business')->count());
    }

    public function test_change_the_rent_on_the_lease_page(): void
    {
        $this->addLeased();
        $plot = $this->plot();

        $this->put(route('panel.plots.lease.update', $plot), ['rent_amount' => '13000', 'rent_freq' => 'yearly', 'next_due_on' => '2027-07-01', 'remind_before_days' => '10'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $schedule = LeaseTerms::current($plot);
        $this->assertSame(1300000, (int) $schedule->amount_paisa);
        $this->assertSame(10, (int) $schedule->remind_before_days);
        $this->assertSame(1, Schedule::withoutGlobalScope('business')->where('asset_id', $plot->getKey())->count());
    }

    public function test_renewal_completes_the_old_schedule_and_starts_a_new_one(): void
    {
        $this->addLeased();
        $plot = $this->plot();
        $old = LeaseTerms::current($plot);

        $this->post(route('panel.plots.lease.renew', $plot), [
            'lease_from' => '2027-07-01', 'lease_to' => '2028-06-30', 'rent_timing' => 'advance',
            'rent_amount' => '13000', 'rent_freq' => 'yearly', 'next_due_on' => '2027-07-01', 'remind_before_days' => '7',
        ])->assertSessionHasNoErrors()->assertRedirect(route('panel.plots.show', $plot));

        $this->assertSame(Schedule::COMPLETED, $old->refresh()->status);
        $new = LeaseTerms::current($plot->refresh());
        $this->assertNotSame((string) $old->getKey(), (string) $new->getKey());
        $this->assertSame(1300000, (int) $new->amount_paisa);
        $this->assertSame('2028-06-30', $plot->typeAttribute('lease_to'));
    }

    public function test_return_ends_the_rent_and_keeps_the_dates(): void
    {
        $this->addLeased();
        $plot = $this->plot();

        $this->post(route('panel.plots.lease.return', $plot), ['returned_on' => '2026-12-01'])->assertRedirect();

        $this->assertNull(LeaseTerms::current($plot));
        $this->assertSame('2026-07-01', $plot->refresh()->typeAttribute('lease_from'));
        $this->assertTrue(AuditLog::query()->where('event', 'agri.farm.lease.returned')->exists());
    }

    public function test_changing_ownership_away_from_lease_ends_the_rent_after_a_confirmation(): void
    {
        $this->addLeased();
        $plot = $this->plot();
        $data = ['name' => 'পুকুর পাড়ের জমি', 'ownership' => 'own', 'area_value' => '33', 'area_unit' => 'decimal'];

        $this->put(route('panel.plots.update', $plot), $data)->assertSessionHasErrors('confirm.lease_end');
        $this->put(route('panel.plots.update', $plot), [...$data, 'confirm' => ['lease_end' => '1']])->assertSessionHasNoErrors();

        $this->assertNull(LeaseTerms::current($plot->refresh()));
        $this->assertNull($plot->owner_party_id);
    }

    public function test_an_own_plot_has_no_lease_page(): void
    {
        $this->post(route('panel.plots.store'), ['name' => 'উত্তরের জমি', 'ownership' => 'own', 'area_value' => '33', 'area_unit' => 'decimal']);
        $own = Asset::withoutGlobalScope('business')->where('name', 'উত্তরের জমি')->firstOrFail();

        $this->post(route('panel.plots.lease.return', $own), ['returned_on' => '2026-12-01'])->assertNotFound();
    }
}
