<?php

namespace App\Modules\CropAlerts\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\CropAlerts\Support\AlertSettings;
use App\Modules\CropAlerts\Support\Sky;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Weather\Support\DayForecast;
use App\Modules\Weather\Support\PlaceForecast;
use App\Modules\Weather\Support\WeatherRules;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M28.02 A farm with a potato field and made-up weather for the tests. Thursday 2026-12-24, 18:12 in Dhaka. Added by hand (batch 25). */
trait CropAlertTestSetup
{
    protected User $user;

    protected Business $business;

    protected Asset $plot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-24 18:12');
        $this->seed([UnitSeeder::class, CropSeeder::class]);
        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner('farm');
        $this->weatherModule($this->business);
        $this->openBusinessAs($this->user, $this->business);
        $this->plot = $this->land('উত্তরের জমি');
        Sky::fake(fn () => null);
    }

    protected function tearDown(): void
    {
        Sky::fake(null);
        parent::tearDown();
    }

    protected function clockAt(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
        CarbonImmutable::setTestNow(CarbonImmutable::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    protected function weatherModule(Business $business, bool $on = true): void
    {
        DB::table('business_modules')->where('business_id', $business->getKey())->where('module', 'M28')->delete();
        DB::table('business_modules')->insert(['id' => (string) Str::uuid7(), 'business_id' => $business->getKey(), 'module' => 'M28', 'enabled' => $on, 'created_at' => now(), 'updated_at' => now()]);
        ModuleSwitch::flush();
        $this->freshAccess();
    }

    protected function land(string $name, ?Business $business = null): Asset
    {
        $asset = new Asset;
        $asset->forceFill(['business_id' => ($business ?? $this->business)->getKey(), 'asset_type' => 'land', 'code' => 'PL-'.Str::random(5), 'name' => $name, 'ownership' => 'own', 'status' => 'active'])->save();

        return $asset;
    }

    /** @param array<string, mixed> $more */
    protected function cycle(string $crop = 'potato', array $more = [], ?Asset $plot = null, ?Business $business = null): Operation
    {
        $cycle = new Operation;
        $cycle->forceFill($more + ['business_id' => ($business ?? $this->business)->getKey(), 'operation_type' => Operation::CROP_CYCLE, 'code' => 'CC-'.Str::random(6), 'title' => $crop, 'status' => 'active', 'starts_on' => '2026-12-01',
            'planned_end_on' => '2027-03-15', 'asset_id' => ($plot ?? $this->plot)->getKey(), 'crop_id' => Crop::query()->where('key', $crop)->value('id'), 'season_key' => 'rabi'])->save();

        return $cycle;
    }

    /** One piece of work of the crop calendar on this day. */
    protected function work(Operation $cycle, string $title, string $type, string $on, string $status = 'pending'): ScheduleOccurrence
    {
        $schedule = new Schedule;
        $schedule->forceFill(['business_id' => $cycle->business_id, 'schedule_type' => Schedule::CROP_TASK, 'title' => $title, 'operation_id' => $cycle->getKey(), 'asset_id' => $cycle->asset_id, 'activity_type' => $type,
            'rule' => ['freq' => 'once'], 'starts_on' => $on, 'attributes' => ['generate_from' => $on], 'status' => Schedule::ACTIVE])->save();
        ScheduleEngine::generate($schedule);
        $row = ScheduleOccurrence::withoutGlobalScope('business')->where('schedule_id', $schedule->getKey())->sole();
        $row->forceFill(['status' => $status])->save();

        return $row;
    }

    /**
     * Made-up weather from today on; the days that are not named are dry and mild.
     *
     * @param  array<string, array<string, mixed>>  $days  Y-m-d => values of DayForecast
     */
    protected function weather(array $days = [], ?CarbonImmutable $fetched = null, bool $stale = false): void
    {
        Sky::fake(fn (Business $b, ?Asset $plot) => self::forecast($days, $fetched, $stale));
    }

    /** @param array<string, array<string, mixed>> $days */
    protected static function forecast(array $days = [], ?CarbonImmutable $fetched = null, bool $stale = false, string $place = 'সাভার, ঢাকা'): PlaceForecast
    {
        $list = [];

        for ($i = 0; $i < 8; $i++) {
            $date = CarbonImmutable::parse(AlertSettings::today())->addDays($i)->toDateString();
            $list[] = WeatherRules::read(new DayForecast(...($days[$date] ?? []) + ['date' => $date, 'min' => 15.0, 'max' => 26.0, 'rain_mm' => 0.0, 'rain_chance' => 5, 'wind_kmh' => 8.0, 'humidity' => 60, 'code' => 'clear']));
        }

        return new PlaceForecast($place, $fetched ?? CarbonImmutable::now(), $stale, $list, substr(md5($place), 0, 12));
    }

    protected const STORM = ['rain_mm' => 40.0, 'rain_chance' => 90, 'wind_kmh' => 80.0, 'code' => 'storm'];

    protected const RAINY = ['rain_mm' => 30.0, 'rain_chance' => 70, 'code' => 'rain'];

    /** @return list<array{0: string, 1: string, 2: int, 3: string}> kind, rule, severity, day it is about */
    protected function kept(): array
    {
        return CropAlert::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->orderBy('created_at')->orderBy('id')->get()->map(fn (CropAlert $a) => [$a->kind, $a->rule, $a->severity, $a->for_day->toDateString()])->all();
    }

    /** Texts in the app, the oldest first. @return list<string> */
    protected function told(string $type = 'crop.alert', ?User $user = null): array
    {
        return Notification::query()->where('type', $type)->where('channel', Notification::IN_APP)->when($user, fn ($q) => $q->where('user_id', $user->getKey()))->orderBy('created_at')->orderBy('id')->get()->map(fn ($n) => $n->title.' | '.$n->body)->all();
    }

    protected function asOwner(): void
    {
        $this->actingAs($this->user)->withSession([CurrentBusiness::SESSION_KEY => $this->business->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($this->user, $this->business->fresh());
    }

    /** @param array<string, mixed> $values */
    protected function set(array $values): void
    {
        AlertSettings::save($this->business, $values);
    }
}
