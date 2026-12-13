<?php

namespace App\Modules\Locations\Tests;

use App\Models\Village;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M03.06 dependent drop-down and search API (SRS Part 2a §3.0.4).
 * Written by hand: children of a parent, the parent is required, only
 * active places, search ranking (exact, starts with, contains), the
 * district filter, the q length rules, and the panel copy of the API.
 */
class LocationApiTest extends TestCase
{
    use LocationTree;
    use RefreshDatabase;

    private array $tree;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tree = $this->locationTree();
        $this->signInFor('admin');
    }

    public function test_children_of_a_parent(): void
    {
        $this->getJson(route('admin.locations.api_children', 'division'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name_bn', 'ঢাকা');

        $this->getJson(route('admin.locations.api_children', ['upazila', 'parent' => $this->tree['district']->id]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            // Ordered by Bangla name: ধামরাই before সাভার.
            ->assertJsonPath('data.0.name_bn', 'ধামরাই')
            ->assertJsonPath('data.1.name_bn', 'সাভার');

        $this->getJson(route('admin.locations.api_children', ['union', 'parent' => $this->tree['savar']->id]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['type' => 'pourashava']);
    }

    public function test_children_need_a_parent(): void
    {
        $this->getJson(route('admin.locations.api_children', 'upazila'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent');

        $this->getJson(route('admin.locations.api_children', ['upazila', 'parent' => 'abc']))
            ->assertStatus(422);
    }

    public function test_merged_and_retired_places_are_not_offered(): void
    {
        $union = $this->tree['union'];
        $target = Village::create(['union_id' => $union->id, 'type' => 'village', 'name_bn' => 'নরসিংহপুর']);
        $this->tree['village']->forceFill(['status' => 'merged', 'replaced_by_id' => $target->id])->save();

        $this->getJson(route('admin.locations.api_children', ['village', 'parent' => $union->id]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name_bn', 'নরসিংহপুর');

        $this->getJson(route('admin.locations.api_search', ['q' => 'জামগ']))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_search_ranks_exact_then_starts_with_then_contains(): void
    {
        $union = $this->tree['union'];
        Village::create(['union_id' => $union->id, 'type' => 'village', 'name_bn' => 'উত্তর চর']);
        Village::create(['union_id' => $union->id, 'type' => 'village', 'name_bn' => 'চরপাড়া']);
        Village::create(['union_id' => $union->id, 'type' => 'village', 'name_bn' => 'চর']);

        $this->getJson(route('admin.locations.api_search', ['q' => 'চর', 'level' => 'village']))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.name_bn', 'চর')
            ->assertJsonPath('data.1.name_bn', 'চরপাড়া')
            ->assertJsonPath('data.2.name_bn', 'উত্তর চর')
            ->assertJsonPath('data.0.display_label', 'চর, আশুলিয়া, সাভার, ঢাকা')
            ->assertJsonPath('data.0.path.0.level', 'division');
    }

    public function test_search_finds_english_names_and_filters_by_district(): void
    {
        $this->getJson(route('admin.locations.api_search', ['q' => 'savar']))
            ->assertOk()
            ->assertJsonFragment(['name_en' => 'Savar']);

        $this->getJson(route('admin.locations.api_search', ['q' => 'আশু', 'district' => $this->tree['district']->id]))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson(route('admin.locations.api_search', ['q' => 'আশু', 'district' => $this->tree['division']->id]))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_search_input_rules(): void
    {
        $this->getJson(route('admin.locations.api_search'))->assertStatus(422)->assertJsonValidationErrors('q');
        $this->getJson(route('admin.locations.api_search', ['q' => 's']))->assertStatus(422)->assertJsonValidationErrors('q');
        $this->getJson(route('admin.locations.api_search', ['q' => str_repeat('ক', 60)]))->assertStatus(422);
        $this->getJson(route('admin.locations.api_search', ['q' => 'চর', 'level' => 'country']))->assertStatus(422);
        $this->getJson(route('admin.locations.api_search', ['q' => 'চর', 'limit' => 500]))->assertStatus(422);

        // One Bangla letter is enough.
        $this->getJson(route('admin.locations.api_search', ['q' => 'স']))->assertOk();
    }

    public function test_panel_members_use_the_panel_copy(): void
    {
        $this->signInOwner();

        $this->getJson(route('panel.locations.api_children', ['upazila', 'parent' => $this->tree['district']->id]))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson(route('panel.locations.api_search', ['q' => 'জামগ']))
            ->assertOk()
            ->assertJsonPath('data.0.name_bn', 'জামগড়া');
    }
}
