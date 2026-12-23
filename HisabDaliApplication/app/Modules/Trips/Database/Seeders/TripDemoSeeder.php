<?php

namespace App\Modules\Trips\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Support\Loads;
use App\Modules\Trips\Support\RoadMoney;
use App\Modules\Trips\Support\TripBook;
use App\Modules\Trips\Support\TripCosts;
use App\Modules\Trips\Support\Trips;
use App\Modules\Vehicles\Support\Vehicles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * M39.04 Local only: three trips of the pickup that TransportDemoSeeder made
 * (one paid, one with a due and goods on the way back, one on the road); it
 * calls fill(). Everything goes the way the pages go and is invented.
 * Running it again adds nothing. Added by hand (batch 24).
 */
class TripDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('local', 'testing')) {
            Business::query()->where('type', 'transport')->get()->each(fn (Business $b) => self::fill($b));
        }
    }

    public static function fill(Business $business): void
    {
        $id = (string) $business->getKey();
        $by = (string) $business->owner_id;
        $truck = Vehicles::query($business)->orderByDesc('assets.code')->get()->first(fn ($a) => in_array(Vehicles::kindOf($a), ['truck', 'pickup'], true));
        $driver = Driver::query()->withoutGlobalScope('business')->where('business_id', $id)->active()->orderByDesc('created_at')->first();

        if ($truck === null || $driver === null || Trip::query()->withoutGlobalScope('business')->where('business_id', $id)->exists()) {
            return;
        }

        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $id, 'module' => 'M39'], ['enabled' => true]);
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $id)->where('code', '1010')->value('id');
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $key = fn () => (string) Str::uuid();
        $load = fn (string $name, string $goods, int $taka, array $more = []) => $more + ['name' => $name, 'goods' => $goods, 'rate' => $taka * 100, 'rate_unit' => 'trip', 'weight_unit' => 'ton', 'weigh_by' => 'loaded', 'key' => $key()];
        $trip = fn (int $ago, string $to, array $first, int $road) => Trips::create($business, ['key' => $key(), 'kind' => Trip::LOAD, 'asset_id' => (string) $truck->getKey(), 'driver_id' => (string) $driver->getKey(), 'route_from' => 'সাভার', 'route_to' => $to, 'from_on' => $day($ago), 'note' => 'নমুনা তথ্য',
            'started' => true, 'load' => $first, 'road' => ['amount' => $road * 100, 'account_id' => $cash, 'key' => $key()]], $by);

        $one = $trip(9, 'কুমিল্লা', $load('নিউ করিম ট্রেডার্স', 'চাল, ৫০ বস্তা', 9000), 4000);
        Trips::finish($one, $day(8), ['fuel_litres' => 32.0], $by);
        RoadMoney::settle($one, ['fuel' => ['amount' => 300000, 'note' => null], 'toll' => ['amount' => 40000, 'note' => 'মেঘনা সেতু'], 'food' => ['amount' => 30000, 'note' => null]], ['day' => $day(8), 'returned' => 30000, 'account_id' => $cash, 'key' => $key()], $by);
        TripBook::receive($one, $one->loads()->firstOrFail(), $day(8), 900000, $cash, $key(), $by);

        $two = $trip(5, 'বগুড়া', $load('মা বস্ত্রালয়', 'কাপড়', 1500, ['rate_unit' => 'ton', 'weight_loaded' => '2.5']), 3000);
        Loads::put($two, null, $load('আলম স্টোর', 'আলু (ফেরার পথে)', 5500, ['from_place' => 'বগুড়া', 'to_place' => 'সাভার']), $by);
        Trips::finish($two, $day(4), [], $by);
        TripCosts::write($two, ['driver_pay' => ['amount' => 80000, 'note' => null], 'loading' => ['amount' => 60000, 'note' => null]], ['day' => $day(4), 'account_id' => $cash, 'key' => $key()], $by);
        RoadMoney::settle($two, ['fuel' => ['amount' => 280000, 'note' => null]], ['day' => $day(4), 'returned' => 0, 'account_id' => $cash, 'key' => $key()], $by);

        $trip(0, 'ময়মনসিংহ', $load('নিউ করিম ট্রেডার্স', 'সার', 7000), 2500);
    }
}
