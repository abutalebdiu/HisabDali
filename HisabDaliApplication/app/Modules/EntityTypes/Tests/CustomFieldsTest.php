<?php

namespace App\Modules\EntityTypes\Tests;

use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Fields\CustomFields;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * M31.06 App\Support\Fields\CustomFields, the shared reader other modules use:
 * definitions for a type and a business type, rules with Bangla digits,
 * unknown keys refused, "visible if", the cast, and the Blade component.
 * Added by hand.
 */
class CustomFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
        $this->seed(PlatformModuleSeeder::class);
        ModuleCatalog::flush();
        $this->seed(EntityTypeSeeder::class);
        CustomFields::flush();
    }

    /** Normalise and validate like a FormRequest would. */
    private function check(string $type, array $input, ?string $businessType = 'farm'): \Illuminate\Validation\Validator
    {
        $defs = CustomFields::forType($type, $businessType);

        return Validator::make(
            ['attributes' => CustomFields::normalize($defs, $input)],
            CustomFields::rules($defs),
            [],
            CustomFields::attributes($defs),
        );
    }

    public function test_for_type_gives_the_type_fields_and_the_every_type_fields(): void
    {
        $this->assertSame(['machine_kind', 'brand', 'model', 'horsepower', 'pump_size_inch', 'rents_out'], CustomFields::forType('asset/machine')->keys()->all());
        $this->assertSame(['brand', 'seasons', 'pack_size'], CustomFields::forType('item/crop')->keys()->all());
        $this->assertSame(['trade_name', 'market_name'], CustomFields::forType('party')->keys()->all());
    }

    public function test_business_type_filters_fields(): void
    {
        $this->assertTrue(CustomFields::forType('asset/pond', 'fish')->has('water_area'));
        $this->assertFalse(CustomFields::forType('asset/pond', 'pharmacy')->has('water_area'));
        $this->assertTrue(CustomFields::forType('asset/pond')->has('water_area'));
    }

    public function test_bangla_digits_pass_and_are_cast_to_numbers(): void
    {
        $v = $this->check('asset/machine', ['machine_kind' => 'tractor', 'horsepower' => '৪৫.৫', 'rents_out' => '1']);

        $this->assertFalse($v->fails(), $v->errors()->toJson());

        $data = CustomFields::cast(CustomFields::forType('asset/machine', 'farm'), $v->validated()['attributes']);
        $this->assertSame(45.5, $data['horsepower']);
        $this->assertTrue($data['rents_out']);
        $this->assertSame('tractor', $data['machine_kind']);
    }

    public function test_required_range_and_options_are_checked(): void
    {
        $this->assertTrue($this->check('asset/machine', ['horsepower' => '10'])->errors()->has('attributes.machine_kind'));
        $this->assertTrue($this->check('asset/machine', ['machine_kind' => 'tractor', 'horsepower' => '১২০০'])->errors()->has('attributes.horsepower'));
        $this->assertTrue($this->check('asset/machine', ['machine_kind' => 'rocket'])->errors()->has('attributes.machine_kind'));
    }

    public function test_unknown_keys_are_refused(): void
    {
        $v = $this->check('asset/machine', ['machine_kind' => 'pump', 'owner_nid' => '1234']);

        $this->assertTrue($v->errors()->has('attributes'));
    }

    public function test_a_field_shows_only_when_its_condition_holds(): void
    {
        $pump = $this->check('asset/machine', ['machine_kind' => 'pump', 'pump_size_inch' => '৩']);
        $this->assertFalse($pump->fails());
        $this->assertEquals(3, $pump->validated()['attributes']['pump_size_inch']);

        $tractor = $this->check('asset/machine', ['machine_kind' => 'tractor', 'pump_size_inch' => '৩']);
        $this->assertFalse($tractor->fails());
        $this->assertArrayNotHasKey('pump_size_inch', $tractor->validated()['attributes']);
    }

    public function test_a_unit_quantity_needs_a_unit_of_its_dimension(): void
    {
        $ok = $this->check('asset/pond', ['water_area' => ['value' => '৬৬', 'unit' => 'decimal']], 'fish');
        $this->assertFalse($ok->fails(), $ok->errors()->toJson());

        $data = CustomFields::cast(CustomFields::forType('asset/pond', 'fish'), $ok->validated()['attributes']);
        $this->assertSame(['value' => 66.0, 'unit' => 'decimal'], $data['water_area']);

        $this->assertTrue($this->check('asset/pond', ['water_area' => ['value' => '৬৬', 'unit' => 'kg']], 'fish')->errors()->has('attributes.water_area.unit'));
    }

    public function test_cast_keeps_stored_values_of_retired_fields(): void
    {
        $defs = CustomFields::forType('asset/machine', 'farm');
        $data = CustomFields::cast($defs, ['brand' => 'কুবোতা'], ['old_colour' => 'লাল', 'brand' => 'ইয়ানমার']);

        $this->assertSame('লাল', $data['old_colour']);
        $this->assertSame('কুবোতা', $data['brand']);
    }

    public function test_the_blade_component_draws_the_fields(): void
    {
        $this->withViewErrors([]); // a page has $errors from the web middleware
        $html = Blade::render(
            '<x-entity_types::custom-fields :definitions="$defs" :values="$values" />',
            ['defs' => CustomFields::forType('asset/machine', 'farm'), 'values' => ['horsepower' => 45]],
        );

        $this->assertStringContainsString('name="attributes[machine_kind]"', $html);
        $this->assertStringContainsString('name="attributes[horsepower]"', $html);
        $this->assertStringContainsString('data-visible-field', $html);
    }
}
