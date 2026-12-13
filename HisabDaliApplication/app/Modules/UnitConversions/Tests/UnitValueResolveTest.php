<?php

namespace App\Modules\UnitConversions\Tests;

use App\Models\Business;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M04.03 BR-UNIT-01 (worked example BR-M04.03-01) and the owner's page
 * "এককের মাপ": business value → upazila → district → whole country, by date.
 */
class UnitValueResolveTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->seed(UnitConversionSeeder::class);
        $this->business = $this->signInOwner()['business'];
    }

    private function unit(string $key): Unit
    {
        return Unit::where('key', $key)->firstOrFail();
    }

    public function test_resolution_order_and_dates(): void
    {
        $maund = $this->unit('maund');
        $bigha = $this->unit('bigha');
        $katha = $this->unit('katha');

        // Whole country 40 kg until the business sets 42 from 1 December.
        $this->assertSame('40', UnitConversion::trim(UnitConversion::resolve($maund, $this->business, null, '2026-12-09')->factor));

        UnitConversion::create(['from_unit_id' => $maund->id, 'to_unit_id' => $this->unit('kg')->id, 'factor' => '42', 'scope' => 'business', 'business_id' => $this->business->id, 'valid_from' => '2026-12-01']);
        $this->assertSame('42', UnitConversion::trim(UnitConversion::resolve($maund, $this->business, null, '2026-12-09')->factor));
        // A sale dated 30 November still uses 40 kg (BR-M04.03-03).
        $this->assertSame('40', UnitConversion::trim(UnitConversion::resolve($maund, $this->business, null, '2026-11-30')->factor));

        // District value, then the upazila's own value wins.
        UnitConversion::create(['from_unit_id' => $bigha->id, 'to_unit_id' => $this->unit('decimal')->id, 'factor' => '30', 'scope' => 'location', 'district' => 'dhaka', 'valid_from' => '2026-01-01']);
        $this->assertSame('30', UnitConversion::trim(UnitConversion::resolve($bigha, $this->business, null, '2026-12-09')->factor));
        UnitConversion::create(['from_unit_id' => $bigha->id, 'to_unit_id' => $this->unit('decimal')->id, 'factor' => '33', 'scope' => 'location', 'district' => 'dhaka', 'upazila' => 'সাভার', 'valid_from' => '2026-01-01']);
        $this->assertSame('33', UnitConversion::trim(UnitConversion::resolve($bigha, $this->business, null, '2026-12-09')->factor));

        // No কাঠা value anywhere: the unit is not usable (MSG-M04.03-03).
        $this->assertNull(UnitConversion::resolve($katha, $this->business));
    }

    public function test_owner_sets_a_business_value(): void
    {
        $this->get(route('panel.unit_values.index'))
            ->assertOk()
            ->assertSee('১ মণ')
            ->assertSee('ঠিক করা নেই');

        $this->get(route('panel.unit_values.edit', 'maund'))->assertOk();

        $this->post(route('panel.unit_values.store', 'maund'), ['factor' => '৪২', 'valid_from' => '2026-12-01'])
            ->assertRedirect(route('panel.unit_values.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('unit_conversions', ['scope' => 'business', 'business_id' => $this->business->id, 'factor' => '42.000000']);

        $this->post(route('panel.unit_values.store', 'maund'), ['factor' => '70', 'valid_from' => '2026-12-05'])
            ->assertSessionHasErrors('factor');

        // Only the listed units, never a base unit.
        $this->get(route('panel.unit_values.edit', 'kg'))->assertNotFound();
    }

    public function test_staff_can_look_but_not_set(): void
    {
        $this->signInStaff($this->business, 'manager');

        $this->get(route('panel.unit_values.index'))->assertOk()->assertDontSee(route('panel.unit_values.edit', 'maund'));
        $this->post(route('panel.unit_values.store', 'maund'), ['factor' => '42', 'valid_from' => '2026-12-01'])->assertForbidden();
    }
}
