<?php

namespace App\Modules\CityBus\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\CityBus\Models\BusRoute;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\CityBus\Models\BusTerms;
use App\Modules\CityBus\Support\OwnerMoney;
use App\Modules\CityBus\Support\Owners;
use App\Modules\CityBus\Support\Sharing;
use App\Modules\CityBus\Support\Sheets;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Vehicles\Database\Seeders\TransportDemoSeeder;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * M40.03 Local only: a bus of the demo transport business with a route, nine
 * days of sheets (one that did not add up, one on which it stood, a draft of
 * today with a round and a ticket book), another owner, some days shared and
 * a part of it paid. Everything is invented (note "নমুনা তথ্য"). Running it
 * again adds nothing. Added by hand (batch 26).
 */
class CityBusDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing') || ($business = TransportDemoSeeder::business()) === null) {
            return;
        }

        TransportDemoSeeder::open($business);

        try {
            self::fill($business);
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    public static function fill(Business $business): void
    {
        $id = (string) $business->getKey();

        if (BusSheet::query()->withoutGlobalScope('business')->where('business_id', $id)->exists()) {
            return;
        }

        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $id, 'module' => 'M40'], ['enabled' => true]);
        BusinessBooks::setUp($business);
        $by = (string) $business->owner_id;
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $id)->where('code', '1010')->value('id');
        $bus = Vehicles::query($business)->get()->first(fn ($a) => Vehicles::kindOf($a) === 'bus')
            ?? Vehicles::save($business, null, ['vehicle_kind' => 'bus', 'reg_no' => 'ঢাকা মেট্রো-ব ১১-০১২৩', 'name' => 'সিটি বাস (নমুনা)', 'ownership' => 'own', 'fuel' => 'diesel', 'seats' => 36, 'stand' => 'গাবতলী']);
        $route = BusRoute::query()->create(['name' => 'নমুনা রুট', 'from_place' => 'গাবতলী', 'to_place' => 'সদরঘাট', 'usual_rounds' => 4, 'fares' => [['name' => 'পুরো পথ', 'paisa' => 3000], ['name' => 'অর্ধেক পথ', 'paisa' => 1500]]]);
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $key = fn () => (string) Str::uuid();
        $crew = ['conductor' => ['name' => 'সোহেল রানা']];
        $sheet = function (int $ago, int $sold, int $fuel, int $short = 0, bool $close = true) use ($business, $bus, $day, $key, $cash, $by, &$crew) {
            $costs = ['fuel' => ['amount' => $fuel * 100, 'bp' => 0, 'note' => null], 'toll' => ['amount' => 12000, 'bp' => 0, 'note' => null], 'food' => ['amount' => 30000, 'bp' => 0, 'note' => null], 'conductor_pay' => ['amount' => 0, 'bp' => 800, 'note' => null]];
            $row = Sheets::write($business, ['key' => $key(), 'asset_id' => (string) $bus->getKey(), 'day' => $day($ago), 'shift' => 'full', 'driver_id' => 'auto', 'rounds' => 4, 'sum' => $sold * 100, 'count' => intdiv($sold, 25), 'costs' => $costs,
                'handed' => $close ? $sold * 100 - $fuel * 100 - 42000 - intdiv($sold * 100 * 8, 100) - $short * 100 : null, 'account_id' => $cash, 'diff_ok' => true, 'fuel_ok' => true, 'note' => 'নমুনা তথ্য', 'close' => $close] + $crew, $by);
            $crew = ['conductor' => ['party_id' => (string) $row->conductor_id]];

            return $row;
        };

        foreach ([[9, 9200, 3100], [8, 10100, 3300], [7, 8800, 3000], [6, 9700, 3200], [4, 10400, 3300], [3, 9900, 3250], [2, 9300, 3100, 150], [1, 10800, 3400]] as $of) {
            $sheet(...$of);
        }

        Sheets::stood($business, ['key' => $key(), 'asset_id' => (string) $bus->getKey(), 'day' => $day(5), 'shift' => 'full', 'stood_reason' => 'repair', 'note' => 'নমুনা তথ্য'], $by);
        $today = $sheet(0, 0, 0, 0, false);
        Sheets::round($today, ['key' => $key(), 'route_id' => (string) $route->getKey(), 'out_at' => '07:10', 'in_at' => '09:40', 'note' => null, 'fares' => [['name' => 'পুরো পথ', 'paisa' => 3000, 'count' => 52], ['name' => 'অর্ধেক পথ', 'paisa' => 1500, 'count' => 31]], 'sum' => 0, 'count' => null]);
        Sheets::book($today, ['key' => $key(), 'round_id' => null, 'name' => 'পুরো পথ', 'fare' => 3000, 'series' => 'ক', 'first' => 101, 'last' => 200, 'returned' => 36]);

        $terms = Owners::set($business, (string) $bus->getKey(), ['from_on' => $day(9), 'owners' => [['party_id' => null, 'name' => 'হাসান মাহমুদ', 'mobile' => null, 'bp' => 4000, 'at' => 0]], 'fee_kind' => BusTerms::NONE, 'fee_paisa' => 0, 'fee_bp' => 0, 'note' => 'নমুনা তথ্য'], $by);
        $work = Sharing::work($business, $bus, $day(9), $day(6));
        Sharing::write($business, $bus, ['key' => $key(), 'from' => $day(9), 'to' => $day(6), 'other' => $work['other'], 'wear' => $work['wear'], 'seen' => $work['result'], 'day' => $day(6)], $by);
        $owner = $terms->owners->firstWhere('party_id', '!=', null)->party;
        OwnerMoney::pay($business, $owner, ['amount' => 500000, 'account_id' => $cash, 'day' => $day(4), 'note' => 'নমুনা তথ্য', 'key' => $key()], $by);
    }
}
