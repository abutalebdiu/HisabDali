<?php

namespace App\Modules\Units\Tests;

use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Units rules added by hand on top of the generated CRUD (SRS Part 1 §5.3, M04.03).
 */
class UnitRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->signInAdmin();
    }

    private function unit(array $overrides = []): array
    {
        return array_replace([
            'key' => 'kg', 'name_bn' => 'কেজি', 'name_en' => 'kg', 'symbol_bn' => 'কেজি', 'symbol_en' => 'kg',
            'dimension' => 'mass', 'is_base' => true, 'sort' => 10,
        ], $overrides);
    }

    public function test_only_one_base_unit_per_dimension(): void
    {
        Unit::create($this->unit());

        $this->withSession(['locale' => 'bn'])
            ->post(route('admin.units.store'), $this->unit(['key' => 'gram', 'name_en' => 'gram', 'name_bn' => 'গ্রাম']))
            ->assertSessionHasErrors(['is_base' => 'ওজন-এর মূল একক আগেই আছে (কেজি)']);

        // Not a base unit: fine.
        $this->post(route('admin.units.store'), $this->unit(['key' => 'gram', 'name_en' => 'gram', 'name_bn' => 'গ্রাম', 'is_base' => '0']))
            ->assertSessionHasNoErrors();

        // Another dimension may have its own base unit.
        $this->post(route('admin.units.store'), $this->unit(['key' => 'litre', 'name_en' => 'litre', 'name_bn' => 'লিটার', 'dimension' => 'volume']))
            ->assertSessionHasNoErrors();
    }

    public function test_the_base_unit_can_be_edited_without_tripping_its_own_rule(): void
    {
        $kg = Unit::create($this->unit());

        $this->put(route('admin.units.update', $kg), $this->unit(['name_en' => 'kilogram']))
            ->assertSessionHasNoErrors();

        $this->assertSame('kilogram', $kg->fresh()->name_en);
    }

    public function test_a_package_unit_cannot_be_a_base_unit(): void
    {
        $this->post(route('admin.units.store'), $this->unit(['key' => 'bag', 'dimension' => 'package']))
            ->assertSessionHasErrors('is_base');
    }

    public function test_the_code_must_be_lower_case_english(): void
    {
        foreach (['KG', 'কেজি', '1kg', 'k g', str_repeat('a', 21)] as $bad) {
            $this->post(route('admin.units.store'), $this->unit(['key' => $bad]))->assertSessionHasErrors('key');
        }
    }

    public function test_an_unknown_dimension_is_refused(): void
    {
        $this->post(route('admin.units.store'), $this->unit(['dimension' => 'speed']))
            ->assertSessionHasErrors('dimension');
    }

    public function test_sort_order_must_be_a_whole_number_in_range(): void
    {
        foreach (['১.৫', '-১', '৪০০০০', 'abc'] as $bad) {
            $this->post(route('admin.units.store'), $this->unit(['sort' => $bad]))->assertSessionHasErrors('sort');
        }
    }

    public function test_names_are_limited_to_30_characters(): void
    {
        $this->post(route('admin.units.store'), $this->unit(['name_bn' => str_repeat('ক', 31)]))
            ->assertSessionHasErrors('name_bn');
    }

    public function test_the_list_shows_bangla_digits_in_bangla(): void
    {
        Unit::create($this->unit(['sort' => 15]));

        $this->withSession(['locale' => 'bn'])->get(route('admin.units.index'))->assertSee('১৫')->assertSee('ওজন');
        $this->withSession(['locale' => 'en'])->get(route('admin.units.index'))->assertSee('15')->assertSee('Weight');
    }
}
