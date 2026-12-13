<?php

namespace App\Modules\Crops\Tests;

use App\Models\Crop;
use App\Models\CropVariety;
use App\Models\Unit;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M04.01 Crop varieties on the crop's page: add, edit, archive, restore,
 * the name rule within a crop and days to harvest (SRS 20 to 400).
 */
class CropVarietyTest extends TestCase
{
    use RefreshDatabase;

    private const VARIETY = [
        'name_bn' => 'ব্রি ধান ২৮',
        'name_en' => 'BRRI dhan28',
        'short_code' => 'BRRI dhan28',
        'duration_days' => 140,
        'seasons' => ['rabi'],
        'sort' => 10,
    ];

    private Crop $rice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->signInFor('admin');

        $kg = Unit::where('key', 'kg')->value('id');
        $this->rice = Crop::create(['key' => 'rice', 'name_bn' => 'ধান', 'name_en' => 'Rice', 'crop_group' => 'rice', 'default_unit_id' => $kg, 'sort' => 10]);
    }

    public function test_a_variety_is_added_on_the_crop_page(): void
    {
        $this->post(route('admin.crops.varieties.store', $this->rice), self::VARIETY)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.crops.show', $this->rice));

        $this->assertDatabaseHas('crop_varieties', ['crop_id' => $this->rice->id, 'name_bn' => 'ব্রি ধান ২৮', 'duration_days' => 140, 'status' => 'active']);
        $this->get(route('admin.crops.show', $this->rice))->assertSee('ব্রি ধান ২৮');
    }

    public function test_days_typed_in_bangla_digits_are_read(): void
    {
        $this->post(route('admin.crops.varieties.store', $this->rice), ['duration_days' => '১৪০'] + self::VARIETY)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('crop_varieties', ['name_bn' => 'ব্রি ধান ২৮', 'duration_days' => 140]);
    }

    public function test_days_to_harvest_must_be_20_to_400(): void
    {
        $this->post(route('admin.crops.varieties.store', $this->rice), ['duration_days' => 900] + self::VARIETY)->assertSessionHasErrors('duration_days');
        $this->post(route('admin.crops.varieties.store', $this->rice), ['duration_days' => 10] + self::VARIETY)->assertSessionHasErrors('duration_days');
    }

    public function test_the_same_name_is_refused_in_one_crop_but_allowed_in_another(): void
    {
        $this->post(route('admin.crops.varieties.store', $this->rice), self::VARIETY)->assertSessionHasNoErrors();
        $this->post(route('admin.crops.varieties.store', $this->rice), self::VARIETY)->assertSessionHasErrors('name_bn');

        $wheat = Crop::create(['key' => 'wheat', 'name_bn' => 'গম', 'name_en' => 'Wheat', 'crop_group' => 'grain', 'default_unit_id' => $this->rice->default_unit_id, 'sort' => 20]);
        $this->post(route('admin.crops.varieties.store', $wheat), self::VARIETY)->assertSessionHasNoErrors();
    }

    public function test_a_variety_is_edited_archived_and_restored(): void
    {
        $this->post(route('admin.crops.varieties.store', $this->rice), self::VARIETY);
        $variety = CropVariety::firstOrFail();

        $this->get(route('admin.crops.varieties.edit', [$this->rice, $variety]))->assertOk();
        $this->put(route('admin.crops.varieties.update', [$this->rice, $variety]), ['duration_days' => 145] + self::VARIETY)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.crops.show', $this->rice));
        $this->assertSame(145, $variety->fresh()->duration_days);

        $this->patch(route('admin.crops.varieties.archive', [$this->rice, $variety]));
        $this->assertSame(CropVariety::ARCHIVED, $variety->fresh()->status);

        $this->patch(route('admin.crops.varieties.restore', [$this->rice, $variety]));
        $this->assertSame(CropVariety::ACTIVE, $variety->fresh()->status);
    }

    public function test_no_new_variety_under_an_archived_crop(): void
    {
        $this->rice->forceFill(['status' => Crop::ARCHIVED])->save();

        $this->post(route('admin.crops.varieties.store', $this->rice), self::VARIETY)->assertSessionHas('error');
        $this->assertDatabaseCount('crop_varieties', 0);
    }

    public function test_a_variety_is_reached_only_through_its_own_crop(): void
    {
        $this->post(route('admin.crops.varieties.store', $this->rice), self::VARIETY);
        $variety = CropVariety::firstOrFail();
        $wheat = Crop::create(['key' => 'wheat', 'name_bn' => 'গম', 'name_en' => 'Wheat', 'crop_group' => 'grain', 'default_unit_id' => $this->rice->default_unit_id, 'sort' => 20]);

        $this->get(route('admin.crops.varieties.edit', [$wheat, $variety]))->assertNotFound();
    }

    public function test_search_finds_a_crop_by_its_variety_in_either_digits(): void
    {
        $this->post(route('admin.crops.varieties.store', $this->rice), self::VARIETY);

        $this->get(route('admin.crops.index', ['q' => 'ব্রি ধান 28']))->assertOk()->assertSee('ধান');
        $this->get(route('admin.crops.index', ['q' => 'dhan28']))->assertOk()->assertSee('ধান');
    }
}
