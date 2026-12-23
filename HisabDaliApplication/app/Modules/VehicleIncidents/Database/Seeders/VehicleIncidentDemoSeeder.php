<?php

namespace App\Modules\VehicleIncidents\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Support\IncidentMoney;
use App\Modules\VehicleIncidents\Support\Incidents;
use App\Modules\Vehicles\Database\Seeders\TransportDemoSeeder;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** M37.06 An accident whose cost the driver bears a part of, and a fine that is still to be paid, for the local demo business of TransportDemoSeeder; it calls fill(). Everything goes through Incidents and IncidentMoney. Added by hand (batch 24). */
class VehicleIncidentDemoSeeder extends Seeder
{
    public function run(): void
    {
        $business = TransportDemoSeeder::business();

        if ($business === null) {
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
        $by = (string) $business->owner_id;
        $vehicles = Vehicles::query($business)->orderBy('code')->limit(2)->get();
        $cash = Account::query()->withoutGlobalScope('business')->where('business_id', $id)->where('code', '1010')->value('id');

        if ($vehicles->count() < 2 || $cash === null || VehicleIncident::query()->withoutGlobalScope('business')->where('business_id', $id)->exists()) {
            return;
        }

        $day = fn (int $days) => CarbonImmutable::now('Asia/Dhaka')->addDays($days)->toDateString();
        $row = fn (array $more) => $more + ['driver' => 'auto', 'at' => null, 'other_side' => null, 'hurt' => 'none', 'police_no' => null, 'expected_paisa' => null, 'deadline_on' => null, 'insurance' => 'none', 'form_key' => (string) Str::uuid()];
        $accident = Incidents::create($business, $row(['kind' => 'accident', 'asset_id' => (string) $vehicles[0]->getKey(), 'day' => $day(-3), 'at' => '10:30', 'place' => 'সাভার বাসস্ট্যান্ড', 'story' => 'নমুনা তথ্য: পেছন থেকে রিকশায় ধাক্কা, সামনের গ্লাস ভেঙেছে।', 'other_side' => 'একটি রিকশা']), $by);
        IncidentMoney::cost($accident, ['amount' => 350000, 'day' => $day(-2), 'what' => 'repair', 'pay' => 'now', 'account_id' => (string) $cash, 'note' => 'গ্লাস বদল', 'key' => (string) Str::uuid()], $by);
        $accident->driver_id === null || IncidentMoney::share($accident, ['amount' => 100000, 'day' => $day(-2), 'note' => 'বেশি জোরে চালাচ্ছিলেন', 'key' => (string) Str::uuid()], $by);
        Incidents::create($business, $row(['kind' => 'fine', 'asset_id' => (string) $vehicles[1]->getKey(), 'day' => $day(-5), 'place' => 'গাবতলী', 'story' => 'নমুনা তথ্য: ভুল জায়গায় গাড়ি থামানো।', 'expected_paisa' => 200000, 'deadline_on' => $day(6)]), $by);
    }
}
