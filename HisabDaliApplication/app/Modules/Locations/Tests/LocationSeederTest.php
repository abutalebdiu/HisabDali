<?php

namespace App\Modules\Locations\Tests;

use App\Models\District;
use App\Models\Division;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\Village;
use App\Modules\Locations\Database\Seeders\LocationSeeder;
use App\Modules\Locations\Models\LocationImport;
use App\Support\Site\Locations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        // 503 upazilas, 13 city corporations and 110 metropolitan thanas (batch 50; before, 495 and 12).
        $this->assertSame(516, Upazila::pickable()->count());
        $this->assertSame(110, Upazila::where('type', 'thana')->count());
        $this->assertSame(0, Upazila::where('type', 'upazila')->where('valid_from', '>', '2000-01-01')->count());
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
        // The centre point of the BBS boundaries (batch 50); the sample had a rough one.
        $this->assertSame('23.879950', (string) $savar->lat);
        $this->assertSame('302672', $savar->geo_code);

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

        $this->assertSame(3, LocationImport::count());
        $this->assertSame($counts, [Division::count(), District::count(), Upazila::count(), Union::count(), Village::count()]);
    }

    /** A database of batch 49: 507 rows without codes, the sample of সাভার, and what an admin did there. */
    public function test_an_older_database_gets_the_codes_and_keeps_what_an_admin_changed(): void
    {
        $this->seed(LocationSeeder::class);
        DB::table('location_imports')->delete();
        $dhaka = District::byKey('dhaka');
        Village::query()->whereHas('union', fn ($q) => $q->where('type', 'pourashava'))->delete();
        DB::table('unions')->whereNotIn('id', Village::query()->pluck('union_id'))->delete();
        DB::table('upazilas')->where('type', 'thana')->delete();
        DB::table('upazilas')->whereNull('geo_code')->where('type', 'upazila')->delete();
        DB::table('upazilas')->update(['geo_code' => null, 'lat' => null, 'lng' => null]);

        $savar = Upazila::findByDistrictKey('dhaka', 'সাভার');
        $savar->forceFill(['lat' => '23.858300', 'lng' => '90.266700'])->save();
        $keraniganj = Upazila::findByDistrictKey('dhaka', 'কেরাণীগঞ্জ');
        $keraniganj->update(['name_bn' => 'কেরানীগঞ্জ সদর']);
        $retired = Upazila::findByDistrictKey('dhaka', 'দোহার');
        $retired->forceFill(['status' => 'retired'])->save();
        $this->assertSame(3, Union::count());

        $this->seed(LocationSeeder::class);

        $this->assertSame(516, Upazila::pickable()->count());
        $this->assertSame(['302672', '23.858300'], [$savar->refresh()->geo_code, $savar->lat]);
        $this->assertSame(['302638', 'কেরানীগঞ্জ সদর', 'active'], [$keraniganj->refresh()->geo_code, $keraniganj->name_bn, $keraniganj->status]);
        $this->assertSame(['retired', null], [$retired->refresh()->status, $retired->geo_code]);
        $this->assertSame(1, Upazila::where('district_id', $dhaka->id)->where('name_en', 'Dohar')->count());
        $this->assertNotNull(Upazila::findByDistrictKey('chattogram', 'ফটিকছড়ি উত্তর'));
        // The three unions of the sample are the ones of the list.
        $this->assertSame(12, Union::where('upazila_id', $savar->id)->where('type', 'union')->count());
        $this->assertSame(8, Village::count());
    }
}
