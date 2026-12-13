<?php

namespace App\Modules\Crops\Tests;

use App\Models\Crop;
use App\Models\Season;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M04.01 / M04.05 Seasons: the seeded list, the edit page and the helpers
 * forDate() (FR-M04.01-03, AC-M04.01-03), labelFor() (FR-M04.01-04),
 * yearLabel() (FR-M04.01-05) and banglaMonth() (BR-M04.05-02).
 */
class SeasonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->seed(CropSeeder::class);
        $this->signInFor('admin');
    }

    public function test_the_seeder_makes_six_seasons_and_the_crop_list(): void
    {
        $this->assertSame(['rabi', 'kharif1', 'kharif2', 'boro', 'aus', 'aman'], Season::orderBy('sort')->pluck('key')->all());
        $this->assertTrue(Crop::where('key', 'rice')->first()->varieties()->count() >= 4);

        // Running it again adds nothing.
        $crops = Crop::count();
        $this->seed(CropSeeder::class);
        $this->assertSame($crops, Crop::count());
    }

    public function test_seasons_page_lists_them(): void
    {
        $this->get(route('admin.crops.seasons.index'))->assertOk()->assertSee('বোরো')->assertSee('খরিফ-২');
    }

    public function test_a_season_label_and_months_are_changed_but_not_its_key(): void
    {
        $aman = Season::where('key', 'aman')->firstOrFail();

        $this->put(route('admin.crops.seasons.update', $aman), ['key' => 'x', 'name_bn' => 'আমন ধান', 'name_en' => 'Aman', 'start_month' => '৩', 'end_month' => 8, 'sort' => 60])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.crops.seasons.index'));

        $this->assertDatabaseHas('seasons', ['id' => $aman->id, 'key' => 'aman', 'name_bn' => 'আমন ধান', 'start_month' => 3]);
    }

    public function test_main_seasons_cannot_share_a_month(): void
    {
        $rabi = Season::where('key', 'rabi')->firstOrFail();

        $this->put(route('admin.crops.seasons.update', $rabi), ['name_bn' => 'রবি', 'name_en' => 'Rabi', 'start_month' => 6, 'end_month' => 11, 'sort' => 10])
            ->assertSessionHasErrors('start_month');
    }

    public function test_bangla_month_follows_the_revised_calendar(): void
    {
        $this->assertSame(8, Season::banglaMonth(CarbonImmutable::create(2026, 12, 9)));
        $this->assertSame(1, Season::banglaMonth(CarbonImmutable::create(2026, 4, 14)));
        $this->assertSame(12, Season::banglaMonth(CarbonImmutable::create(2026, 4, 13)));
    }

    public function test_season_for_a_date_and_the_rice_label(): void
    {
        $date = CarbonImmutable::create(2026, 12, 9);

        $this->assertSame('rabi', Season::forDate($date)?->key);
        $this->assertSame('kharif2', Season::forDate(CarbonImmutable::create(2026, 7, 20))?->key);
        $this->assertSame('রবি (বোরো)', Season::labelFor('rabi', 'rice'));
        $this->assertSame('রবি', Season::labelFor('rabi', 'wheat'));
        $this->assertSame('2026-27', Season::yearLabel('rabi', $date));
        $this->assertSame('2026-27', Season::yearLabel('rabi', CarbonImmutable::create(2027, 1, 10)));
        $this->assertSame('2026', Season::yearLabel('kharif2', CarbonImmutable::create(2026, 7, 20)));
    }
}
