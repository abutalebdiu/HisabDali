<?php

namespace App\Modules\Farm\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M05.02 / M05.04 Plots: land assets with area in the local unit, own /
 * lease / borga with the landlord, rules and confirmations, list filters,
 * CSV export without GPS, other business 404.
 * Written by hand, not run yet (no vendor/ in the build box).
 */
class PlotTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Dhaka'));
        $this->seed(UnitSeeder::class);
        $this->seed(EntityTypeSeeder::class);
        $this->seed(AssetTypeSeeder::class);
        $this->owner = $this->signInOwner('farm');
        $this->partsOn($this->owner['business'], 'M34');
    }

    private function landlord(string $name = 'করিম মিয়া'): Party
    {
        $party = new Party(['name' => $name]);
        $party->save();
        $party->roles()->create(['role_key' => 'landlord']);

        return $party;
    }

    private function add(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.plots.store'), array_replace_recursive([
            'name' => 'উত্তরের জমি',
            'ownership' => 'own',
            'area_value' => '৩৩',
            'area_unit' => 'decimal',
            'attributes' => ['mouza' => 'কলমা', 'dag_no' => '123', 'land_class' => 'medium_high'],
        ], $changes));
    }

    private function plot(string $name): Asset
    {
        return Asset::withoutGlobalScope('business')->where('name', $name)->firstOrFail();
    }

    public function test_add_an_own_plot_in_decimals(): void
    {
        $this->add()->assertSessionHasNoErrors()->assertRedirect();

        $plot = $this->plot('উত্তরের জমি');
        $this->assertSame('land', $plot->asset_type);
        $this->assertSame('PL-001', $plot->code);
        $this->assertEquals(33.0, (float) $plot->area_dec);
        $this->assertSame('কলমা', $plot->typeAttribute('mouza'));
        $this->assertNull($plot->owner_party_id);

        $this->get(route('panel.plots.show', $plot))->assertOk()->assertSee('PL-001')->assertSee(__('documents.no_photos_land'));
    }

    public function test_a_unit_without_a_value_here_is_refused(): void
    {
        // No বিঘা value is set for this place or business in the test database.
        $this->add(['area_unit' => 'bigha', 'area_value' => '1'])->assertSessionHasErrors('area_unit');
        $this->assertSame(0, Asset::withoutGlobalScope('business')->count());
    }

    public function test_a_borga_plot_needs_the_landlord_and_a_zero_share_asks_first(): void
    {
        $this->add(['name' => 'নদীর ধারের জমি', 'ownership' => 'borga', 'attributes' => ['share_pct' => '50']])
            ->assertSessionHasErrors('owner_party_id');

        $hasan = $this->landlord('হাসান আলী');
        $this->add(['name' => 'নদীর ধারের জমি', 'ownership' => 'borga', 'owner_party_id' => $hasan->getKey(), 'attributes' => ['share_pct' => '0', 'share_applies_to' => 'main_only', 'dag_no' => '124']])
            ->assertSessionHasErrors('confirm.zero_share');

        $this->add(['name' => 'নদীর ধারের জমি', 'ownership' => 'borga', 'owner_party_id' => $hasan->getKey(), 'attributes' => ['share_pct' => '৫০', 'share_applies_to' => 'main_only', 'dag_no' => '124']])
            ->assertSessionHasNoErrors();
        $plot = $this->plot('নদীর ধারের জমি');
        $this->assertSame((string) $hasan->getKey(), (string) $plot->owner_party_id);
        $this->assertEquals(50, $plot->typeAttribute('share_pct'));
    }

    public function test_the_same_mouza_and_dag_asks_first(): void
    {
        $this->add();
        $this->add(['name' => 'দক্ষিণের জমি'])->assertSessionHasErrors('confirm.same_dag');
        $this->add(['name' => 'দক্ষিণের জমি', 'confirm' => ['same_dag' => '1']])->assertSessionHasNoErrors();
    }

    public function test_the_list_filters_by_ownership(): void
    {
        $karim = $this->landlord();
        $this->add();
        $this->add(['name' => 'পুকুর পাড়ের জমি', 'ownership' => 'lease', 'owner_party_id' => $karim->getKey(),
            'attributes' => ['dag_no' => '200', 'lease_from' => '2026-07-01', 'lease_to' => '2027-06-30', 'rent_timing' => 'advance']]);

        $this->get(route('panel.plots.index', ['filter' => 'lease']))->assertOk()
            ->assertSee('পুকুর পাড়ের জমি')->assertDontSee('উত্তরের জমি');
        $this->get(route('panel.plots.index', ['filter' => 'own']))->assertOk()
            ->assertSee('উত্তরের জমি')->assertDontSee('পুকুর পাড়ের জমি');
    }

    public function test_export_is_a_csv_without_gps_and_is_audited(): void
    {
        $this->add(['lat' => '23.8500', 'lng' => '90.2600']);

        $response = $this->get(route('panel.plots.export'))->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('PL-001', $csv);
        $this->assertStringNotContainsString('23.85', $csv);
        $this->assertTrue(AuditLog::query()->where('event', 'agri.farm.plot.exported')->exists());
    }

    public function test_archive_needs_no_reason_and_a_free_plot_can_be_deleted(): void
    {
        $this->add();
        $plot = $this->plot('উত্তরের জমি');

        $this->post(route('panel.plots.status', $plot), ['status' => 'archived'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('archived', $plot->refresh()->status);
        $this->post(route('panel.plots.restore', $plot))->assertRedirect();

        $this->delete(route('panel.plots.destroy', $plot))->assertRedirect(route('panel.plots.index'));
        $this->assertNull(Asset::withoutGlobalScope('business')->find($plot->getKey()));
    }

    public function test_a_machine_is_not_a_plot_and_other_businesses_get_404(): void
    {
        $this->add();
        $plot = $this->plot('উত্তরের জমি');
        $this->post(route('panel.assets.store'), ['asset_type' => 'machine', 'name' => 'সেচ পাম্প', 'ownership' => 'own', 'attributes' => ['machine_kind' => 'pump']]);
        $pump = Asset::withoutGlobalScope('business')->where('name', 'সেচ পাম্প')->firstOrFail();

        $this->get(route('panel.plots.show', $pump))->assertNotFound();

        $this->signInOwner('farm');
        $this->get(route('panel.plots.show', $plot))->assertNotFound();
    }
}
