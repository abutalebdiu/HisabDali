<?php

namespace App\Modules\Weather\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\District;
use App\Models\Division;
use App\Models\Upazila;
use App\Modules\Weather\Support\Services;
use App\Modules\Weather\Support\WeatherSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

/** M28.01 A farm in Savar with the weather on, two districts, and answers of the two services as they document them. Nothing goes out. Added by hand (batch 25). */
trait WeatherTestSetup
{
    use RefreshDatabase;

    private const KEY = 'secret-key-12345';

    private District $dhaka;

    private District $bogura;

    private Upazila $savar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00', 'Asia/Dhaka'));
        WeatherSettings::fake(null);
        $division = Division::query()->create(['name_bn' => 'পরীক্ষা বিভাগ', 'name_en' => 'Test Division']);
        $district = fn (string $key, string $bn, string $en) => District::byKey($key) ?? District::query()->create(['division_id' => $division->id, 'key' => $key, 'name_bn' => $bn, 'name_en' => $en]);
        $this->dhaka = $district('dhaka', 'ঢাকা', 'Dhaka');
        $this->bogura = $district('bogura', 'বগুড়া', 'Bogura');
        $this->savar = Upazila::query()->create(['district_id' => $this->dhaka->id, 'name_bn' => 'সাভার', 'name_en' => 'Savar', 'lat' => '23.858300', 'lng' => '90.266700']);
    }

    protected function tearDown(): void
    {
        WeatherSettings::fake(null);
        $this->travelBack();
        parent::tearDown();
    }

    /** A signed-in owner of a farm in Savar with M28 on. */
    private function farm(string $upazila = 'সাভার', string $district = 'dhaka'): Business
    {
        $owner = $this->signInOwner('farm');
        $business = $owner['business'];
        $business->forceFill(['district' => $district, 'upazila' => $upazila])->save();
        BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => 'M28'], ['enabled' => true]);
        $owner['user']->forceFill(['last_login_at' => now()])->save();

        return $business;
    }

    private function plot(Business $business, string $name, ?District $district = null, ?Upazila $upazila = null): Asset
    {
        $asset = new Asset;
        $asset->forceFill(['business_id' => $business->id, 'asset_type' => 'land', 'code' => 'T-'.$name, 'name' => $name, 'area_dec' => '33', 'district_id' => $district?->id, 'upazila_id' => $upazila?->id])->save();

        return $asset;
    }

    private function serviceOn(string $service = 'open_meteo'): void
    {
        Services::save($service, true, $service === 'fake' ? null : self::KEY, false);
    }

    /** What Open-Meteo answers: day by day [code, max, min, rain, chance, wind, humidity], from today. @param list<array<int, mixed>> $days @return array<string, mixed> */
    private function openMeteo(array $days = [[2, 28.4, 17.2, 0, 10, 9.4, 70], [95, 27.1, 18.9, 31.5, 80, 28.8, 88], [65, 25, 18, 52, 90, 20, 95]]): array
    {
        $names = ['weather_code', 'temperature_2m_max', 'temperature_2m_min', 'precipitation_sum', 'precipitation_probability_max', 'wind_speed_10m_max', 'relative_humidity_2m_mean'];
        $daily = ['time' => array_map(fn (int $i) => CarbonImmutable::now('Asia/Dhaka')->addDays($i)->toDateString(), array_keys($days))];
        foreach ($names as $i => $name) {
            $daily[$name] = array_column($days, $i);
        }

        return ['latitude' => 23.86, 'longitude' => 90.27, 'timezone' => 'Asia/Dhaka', 'daily' => $daily];
    }

    /** The key may never be found in a text that people or logs see. */
    private function assertNoKey(string $text): void
    {
        $this->assertStringNotContainsString(self::KEY, $text);
    }
}
