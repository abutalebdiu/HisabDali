<?php

namespace App\Modules\Locations\Tests;

use App\Models\District;
use App\Models\Division;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\Village;

/**
 * A small location tree for tests: ঢাকা বিভাগ → ঢাকা জেলা → সাভার, ধামরাই
 * → আশুলিয়া (union), সাভার পৌরসভা (pourashava) → জামগড়া (village).
 * Added by hand; used by the Locations and Villages tests.
 */
trait LocationTree
{
    /** @return array{division: Division, district: District, savar: Upazila, dhamrai: Upazila, union: Union, pourashava: Union, village: Village} */
    protected function locationTree(): array
    {
        $division = Division::create(['key' => 'dhaka', 'name_bn' => 'ঢাকা', 'name_en' => 'Dhaka', 'geo_code' => '30']);
        $district = District::create(['division_id' => $division->id, 'key' => 'dhaka', 'name_bn' => 'ঢাকা', 'name_en' => 'Dhaka', 'geo_code' => '3026']);
        $savar = Upazila::create(['district_id' => $district->id, 'type' => 'upazila', 'name_bn' => 'সাভার', 'name_en' => 'Savar', 'geo_code' => '302672']);
        $dhamrai = Upazila::create(['district_id' => $district->id, 'type' => 'upazila', 'name_bn' => 'ধামরাই', 'name_en' => 'Dhamrai', 'geo_code' => '302614']);
        $union = Union::create(['upazila_id' => $savar->id, 'type' => 'union', 'name_bn' => 'আশুলিয়া', 'name_en' => 'Ashulia']);
        $pourashava = Union::create(['upazila_id' => $savar->id, 'type' => 'pourashava', 'name_bn' => 'সাভার পৌরসভা', 'name_en' => 'Savar Pourashava']);
        $village = Village::create(['union_id' => $union->id, 'type' => 'village', 'name_bn' => 'জামগড়া', 'name_en' => 'Jamgora']);

        return compact('division', 'district', 'savar', 'dhamrai', 'union', 'pourashava', 'village');
    }
}
