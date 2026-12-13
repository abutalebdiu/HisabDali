<?php

namespace App\Modules\Farm\Tests;

use App\Models\AuditLog;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Farm\Support\FarmTotals;
use App\Modules\Parties\Models\Party;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M05.01 Farm profile: land totals from the plots, the farm facts kept in
 * business settings without touching other settings, year rule, rights.
 * Written by hand, not run yet (no vendor/ in the build box).
 */
class FarmProfileTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->seed(EntityTypeSeeder::class);
        $this->seed(AssetTypeSeeder::class);
        $this->owner = $this->signInOwner('farm');
    }

    public function test_land_totals_add_up_by_ownership(): void
    {
        $karim = new Party(['name' => 'করিম মিয়া']);
        $karim->save();
        $business = $this->owner['business'];

        AssetRegister::create('land', ['name' => 'উত্তরের জমি', 'ownership' => 'own', 'area_value' => 33, 'area_unit' => 'decimal'], [], $business);
        AssetRegister::create('land', ['name' => 'নদীর ধারের জমি', 'ownership' => 'borga', 'owner_party_id' => $karim->getKey(), 'area_value' => 50, 'area_unit' => 'decimal'], ['share_pct' => 50, 'share_applies_to' => 'main_only'], $business);

        $land = FarmTotals::land((string) $business->getKey());
        $this->assertEquals(83.0, $land['total']);
        $this->assertEquals(33.0, $land['own']);
        $this->assertEquals(50.0, $land['borga']);
        $this->assertEquals(0.0, $land['lease']);
        $this->assertSame(2, $land['plots']);

        $this->get(route('panel.farm.show'))->assertOk()->assertSee($business->name)->assertSee('মোট জমি');
    }

    public function test_saving_the_farm_facts_keeps_other_settings(): void
    {
        $business = $this->owner['business'];
        $business->forceFill(['settings' => [...(array) $business->settings, 'area_display_unit' => 'bigha']])->save();

        $this->put(route('panel.farm.update'), ['facts' => ['farming_since' => '২০০৮', 'family_workers' => '3', 'usual_market' => 'সাভার বাজার']])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.farm.show'));

        $settings = (array) $business->refresh()->settings;
        $this->assertEquals(2008, $settings['farming_since']);
        $this->assertSame('সাভার বাজার', $settings['usual_market']);
        $this->assertSame('bigha', $settings['area_display_unit']);
        $this->assertTrue(AuditLog::query()->where('event', 'agri.farm.farm.updated')->exists());
    }

    public function test_a_year_out_of_range_is_refused(): void
    {
        $this->put(route('panel.farm.update'), ['facts' => ['farming_since' => '1900']])
            ->assertSessionHasErrors(['facts.farming_since' => __('farm.year_invalid')]);
        $this->put(route('panel.farm.update'), ['facts' => ['farming_since' => (string) (now('Asia/Dhaka')->year + 1)]])
            ->assertSessionHasErrors('facts.farming_since');
    }

    public function test_data_entry_sees_the_farm_but_cannot_change_it(): void
    {
        $this->signInStaff($this->owner['business'], 'data_entry');

        $this->get(route('panel.farm.show'))->assertOk();
        $this->get(route('panel.farm.edit'))->assertForbidden();
    }
}
