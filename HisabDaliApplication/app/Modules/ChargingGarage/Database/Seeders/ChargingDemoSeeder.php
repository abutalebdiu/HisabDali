<?php

namespace App\Modules\ChargingGarage\Database\Seeders;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Budgets\Support\Months;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\ChargingGarage\Support\Bill;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\ChargingGarage\Support\GarageVehicles;
use App\Modules\ChargingGarage\Support\Logs;
use App\Modules\ChargingGarage\Support\Rates;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Vehicles\Database\Seeders\TransportDemoSeeder;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * M40.04 Local only: a small charging garage of the demo transport business:
 * customers who pay by the charge, by the unit and by the month, one own
 * vehicle, and five nights. Names say "নমুনা", prices and units are invented.
 * Running it again adds nothing. Added by hand (batch 26).
 */
class ChargingDemoSeeder extends Seeder
{
    private const NOTE = 'নমুনা তথ্য';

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
        if (ChargingVehicle::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M40'], ['enabled' => true]);
        BusinessBooks::setUp($business);
        $by = (string) $business->owner_id;
        $since = Months::first(Months::add(Months::now(), -1));
        $cash = (string) Bill::accounts((string) $business->getKey())->first()?->getKey();

        foreach ([[ChargingRate::CHARGE, null, 12000], [ChargingRate::CHARGE, 'erickshaw', 8000], [ChargingRate::UNIT, null, 1500], [ChargingRate::MONTH, null, 300000]] as [$what, $kind, $paisa]) {
            Rates::set($business, $what, $kind, null, $since, $paisa, $by);
        }

        $make = fn (string $customer, string $name, string $kind, string $billBy, bool $regular = true) => GarageVehicles::save($business, null, ['whose' => 'customer', 'customer_name' => $customer.' (নমুনা)', 'name' => $name, 'kind' => $kind, 'bill_by' => $billBy, 'regular' => $regular, 'since_on' => $since, 'note' => self::NOTE], $by);
        $vehicles = ['charge' => $make('সোহেল মিয়া', 'সবুজ ইজিবাইক', 'easybike', 'charge'), 'small' => $make('জলিল শেখ', 'ব্যাটারি রিকশা ৭', 'erickshaw', 'charge'), 'unit' => $make('বাবুল হোসেন', 'হলুদ অটো', 'auto', 'unit'), 'month' => $make('মতিন আলী', 'সাদা ইজিবাইক', 'easybike', 'month')];
        $own = Vehicles::query($business)->orderBy('assets.code')->get()->first(fn (Asset $v) => Vehicles::kindOf($v) === 'easybike');
        $own === null || $vehicles['own'] = GarageVehicles::save($business, null, ['whose' => 'own', 'asset_id' => (string) $own->getKey(), 'kind' => 'easybike', 'regular' => true, 'since_on' => $since, 'note' => self::NOTE], $by);
        $meter = 1200000;

        foreach (range(5, 1) as $ago) {
            $night = CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();

            if (! ChargingSettings::isOpen($business, $night)) {
                continue;
            }

            foreach ($vehicles as $key => $vehicle) {
                $data = ['form_key' => (string) Str::uuid(), 'state' => $key === 'small' && $ago === 3 ? ChargingLog::ABSENT : ChargingLog::CHARGED, 'paid_by' => $key === 'unit' || ($key === 'charge' && $ago < 3) ? 'credit' : 'now', 'account_id' => $cash, 'note' => self::NOTE];

                if ($key === 'unit') {
                    $data += ['before' => $meter, 'after' => $meter += 9000 + $ago * 200];
                }

                Logs::write($business, $vehicle, $night, $data, $by);
            }
        }
    }
}
