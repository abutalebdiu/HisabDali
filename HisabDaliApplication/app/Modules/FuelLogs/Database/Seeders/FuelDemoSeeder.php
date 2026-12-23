<?php

namespace App\Modules\FuelLogs\Database\Seeders;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Support\Fills;
use App\Modules\FuelLogs\Support\Tanks;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Vehicles\Database\Seeders\TransportDemoSeeder;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * M40.02 Local only: some weeks of fuel of the pickup and the first CNG of
 * the demo transport business: a pump on credit, a part fill, one round
 * that went less far. Prices and km are invented (note "নমুনা তথ্য").
 * Running it again adds nothing. Added by hand (batch 25).
 */
class FuelDemoSeeder extends Seeder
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
        if (FuelFill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M40'], ['enabled' => true]);
        BusinessBooks::setUp($business);
        $cash = (string) Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
        $vehicles = Vehicles::query($business)->orderBy('assets.code')->get();
        $by = (string) $business->owner_id;
        $write = fn (Asset $vehicle, string $kind, int $ago, float $qty, int $rate, ?int $km, array $more = []) => Fills::write($vehicle, $more + ['form_key' => (string) Str::uuid(), 'at' => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->setTime(8, 30), 'kind' => $kind,
            'qty' => (int) round($qty * 1000), 'rate' => $rate, 'is_full' => true, 'meter_broken' => $km === null, 'value' => $km, 'operation_id' => 'none', 'paid_by' => FuelFill::NOW, 'payment_account_id' => $cash, 'pump_name' => 'নমুনা ফিলিং স্টেশন', 'note' => 'নমুনা তথ্য', 'confirm' => true], $by);
        $pickup = $vehicles->first(fn (Asset $v) => in_array(Vehicles::kindOf($v), ['pickup', 'truck'], true));

        if ($pickup !== null) {
            Tanks::save($pickup, ['diesel' => ['size' => '60', 'expected' => null]], $by);

            foreach ([[40, 45, 52000, []], [34, 40, 52400, []], [29, 15, 52560, ['is_full' => false]], [25, 28, 52830, ['paid_by' => FuelFill::CREDIT]], [18, 42, 53240, []], [11, 41, 53650, []], [3, 44, 53960, []]] as [$ago, $qty, $km, $more]) {
                $write($pickup, 'diesel', $ago, $qty, 10000, $km, $more);
            }
        }

        $cng = $vehicles->first(fn (Asset $v) => Vehicles::kindOf($v) === 'cng');

        if ($cng !== null) {
            // The driver pays his gas himself, so it is no cost of the business.
            foreach ([[12, 7, 8000], [8, 6.5, 8160], [4, 7, 8330]] as [$ago, $qty, $km]) {
                $write($cng, 'cng', $ago, $qty, 5000, $km, ['paid_by' => FuelFill::DRIVER]);
            }
        }
    }
}
