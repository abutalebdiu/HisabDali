<?php

namespace App\Modules\MarketPrices\Tests;

use App\Models\District;
use App\Models\Division;
use App\Models\Upazila;

/** A small country for the tests: Dhaka (Savar, Dhamrai) and Gazipur in one division, Bogura (Sherpur) in another. */
trait MakesPlaces
{
    protected Upazila $upazila;

    /** @var array<string, Upazila> */
    protected array $upazilas = [];

    protected function seedPlace(): void
    {
        if (isset($this->upazila)) {
            return;
        }

        foreach (['dhaka' => ['ঢাকা', 'Dhaka'], 'rajshahi' => ['রাজশাহী', 'Rajshahi']] as $key => [$bn, $en]) {
            $divisions[$key] = Division::query()->firstOrCreate(['key' => $key], ['name_bn' => $bn, 'name_en' => $en]);
        }

        foreach ([['savar', 'dhaka', 'dhaka', 'ঢাকা', 'Dhaka', 'সাভার', 'Savar'], ['dhamrai', 'dhaka', 'dhaka', 'ঢাকা', 'Dhaka', 'ধামরাই', 'Dhamrai'], ['kaliakair', 'dhaka', 'gazipur', 'গাজীপুর', 'Gazipur', 'কালিয়াকৈর', 'Kaliakair'], ['sherpur', 'rajshahi', 'bogura', 'বগুড়া', 'Bogura', 'শেরপুর', 'Sherpur']] as [$short, $division, $key, $bn, $en, $name, $nameEn]) {
            $district = District::query()->firstOrCreate(['key' => $key], ['division_id' => $divisions[$division]->getKey(), 'name_bn' => $bn, 'name_en' => $en]);
            $this->upazilas[$short] = Upazila::query()->firstOrCreate(['district_id' => $district->getKey(), 'name_bn' => $name], ['name_en' => $nameEn, 'type' => 'upazila']);
        }

        $this->upazila = $this->upazilas['savar'];
    }
}
