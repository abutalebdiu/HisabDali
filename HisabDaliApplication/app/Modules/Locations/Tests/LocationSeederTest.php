<?php

namespace App\Modules\Locations\Tests;

use App\Models\District;
use App\Models\Division;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\Village;
use App\Modules\Locations\Database\Seeders\LocationSeeder;
use App\Support\Site\Locations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The starting location data (LocationSeeder). Written by hand: counts,
 * the old district keys still map, geo codes nest, the সাভার sample, and a
 * second run adds nothing.
 */
class LocationSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_divisions_districts_and_upazilas_are_seeded(): void
    {
        $this->seed(LocationSeeder::class);

        $this->assertSame(8, Division::count());
        $this->assertSame(64, District::count());
        $this->assertSame(507, Upazila::count());
        $this->assertGreaterThan(0, Upazila::where('type', 'city_corporation')->count());

        // Every old district key (App\Support\Site\Locations) has a row.
        $this->assertEqualsCanonicalizing(array_keys(Locations::districts()), array_keys(District::keyMap()));

        $dhaka = District::byKey('dhaka');
        $this->assertSame('3026', $dhaka->geo_code);
        $this->assertSame('30', $dhaka->division->geo_code);
        $this->assertTrue(str_starts_with($dhaka->geo_code, $dhaka->division->geo_code));
    }

    public function test_old_district_key_and_upazila_name_find_the_row(): void
    {
        $this->seed(LocationSeeder::class);

        $savar = Upazila::findByDistrictKey('dhaka', 'সাভার');
        $this->assertNotNull($savar);
        $this->assertSame('Savar', $savar->name_en);
        $this->assertSame('23.858300', (string) $savar->lat);

        $this->assertTrue($savar->is(Upazila::findByDistrictKey('dhaka', 'সাভার উপজেলা')));
        $this->assertTrue($savar->is(Upazila::findByDistrictKey('dhaka', 'Savar')));
        $this->assertNull(Upazila::findByDistrictKey('dhaka', 'কোথাও নেই'));
        $this->assertNull(Upazila::findByDistrictKey('nowhere', 'সাভার'));
    }

    public function test_savar_sample(): void
    {
        $this->seed(LocationSeeder::class);

        $savar = Upazila::findByDistrictKey('dhaka', 'সাভার');
        $this->assertSame(13, Union::where('upazila_id', $savar->id)->count());
        $this->assertSame(1, Union::where('upazila_id', $savar->id)->where('type', 'pourashava')->count());

        $village = Village::where('name_bn', 'জামগড়া')->firstOrFail();
        $this->assertSame('জামগড়া, আশুলিয়া, সাভার, ঢাকা', $village->displayLabel());
        $this->assertSame(3, Village::where('type', 'mahalla')->count());
    }

    public function test_running_twice_adds_nothing(): void
    {
        $this->seed(LocationSeeder::class);
        $counts = [Division::count(), District::count(), Upazila::count(), Union::count(), Village::count()];

        $this->seed(LocationSeeder::class);

        $this->assertSame($counts, [Division::count(), District::count(), Upazila::count(), Union::count(), Village::count()]);
    }
}
