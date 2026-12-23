<?php

namespace App\Modules\CropAlerts\Tests;

use App\Models\Crop;
use App\Models\Operation;
use App\Models\Schedule;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\CropAlerts\Support\Alerts;
use App\Modules\CropAlerts\Support\Sky;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Weather\Support\Fetching;
use App\Modules\Weather\Support\Places;
use App\Modules\Weather\Tests\WeatherTestSetup;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M28.01 and M28.02 together: what the service answered (a fake answer) is kept, and the evening tells what it means for the work. Added by hand (batch 25). */
class RealWeatherTest extends TestCase
{
    use WeatherTestSetup;

    public function test_from_the_answer_of_the_service_to_the_notice(): void
    {
        Sky::fake(null);
        $this->seed([UnitSeeder::class, CropSeeder::class]);
        $business = $this->farm();
        $this->serviceOn();
        // Today dry, tomorrow heavy rain, then two dry days.
        Http::fake(['customer-api.open-meteo.com/*' => Http::response($this->openMeteo([[2, 28, 17, 0, 10, 9, 70], [65, 25, 18, 52, 90, 20, 95], [2, 27, 17, 0, 5, 9, 70], [2, 27, 17, 0, 5, 9, 70]]))]);
        Places::collect();
        Fetching::run();

        $cycle = new Operation;
        $cycle->forceFill(['business_id' => $business->id, 'operation_type' => 'crop_cycle', 'code' => 'CC-1', 'title' => 'আলু', 'status' => 'harvesting', 'starts_on' => '2026-10-01', 'planned_end_on' => '2026-12-28', 'asset_id' => $this->plot($business, 'উত্তরের জমি')->id, 'crop_id' => Crop::query()->where('key', 'potato')->value('id'), 'season_key' => 'rabi'])->save();
        $schedule = new Schedule;
        $schedule->forceFill(['business_id' => $business->id, 'schedule_type' => 'crop_task', 'title' => 'বালাইনাশক দেখুন', 'operation_id' => $cycle->id, 'activity_type' => 'pesticide', 'rule' => ['freq' => 'once'], 'starts_on' => '2026-12-21', 'attributes' => ['generate_from' => '2026-12-20'], 'status' => 'active'])->save();
        ScheduleEngine::generate($schedule);

        $this->travelTo(now('Asia/Dhaka')->setTime(18, 12));
        $this->assertSame(['evening' => 1, 'sudden' => 0], Alerts::run());
        $this->assertSame([['danger', 'harvest_rain'], ['task', 'weather']], CropAlert::withoutGlobalScope('business')->orderBy('kind')->get()->map(fn ($a) => [$a->kind, $a->rule])->all());
        $this->assertSame('2026-12-22', CropAlert::withoutGlobalScope('business')->where('kind', 'task')->sole()->data['better']);
        $this->get(route('panel.weather.index'))->assertOk()->assertSee(route('panel.crop_alerts.index'));
        $this->get(route('panel.crop_alerts.agenda'))->assertOk()->assertSee('ভারী বৃষ্টি')->assertSee('না করাই ভালো');
    }
}
