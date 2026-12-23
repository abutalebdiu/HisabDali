<?php

namespace App\Modules\Weather\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Setting;
use App\Modules\Weather\Support\Fetching;
use App\Modules\Weather\Support\Places;
use App\Modules\Weather\Support\Services;
use App\Modules\Weather\Support\WeatherSettings;
use Illuminate\Database\Seeder;

/** M28.01 Local demo: made-up weather ("নমুনা", nothing goes out) for "রহিম খামার". Only while no admin saved anything about the weather. Safe to run again. Added by hand (batch 25). */
class WeatherDemoSeeder extends Seeder
{
    public function run(): void
    {
        $farm = Business::query()->where('name', 'রহিম খামার')->where('status', 'active')->first();

        if ($farm === null || ! in_array('fake', Services::choices(), true)) {
            $this->command?->warn('WeatherDemoSeeder: রহিম খামার is missing; no demo weather.');

            return;
        }

        BusinessModule::query()->firstOrCreate(['business_id' => $farm->id, 'module' => 'M28'], ['enabled' => true]);

        if (Setting::query()->whereKey(WeatherSettings::KEY)->doesntExist()) {
            Services::save('fake', true, null, false);
        }

        // A real service is asked by the job only, never by a seeder.
        if (Services::isOn() && Services::chosen() === 'fake') {
            Places::collect();
            ($home = Places::ofBusiness($farm)) !== null && Places::want($home);
            Fetching::run();
        }
    }
}
