<?php

namespace App\Modules\VehicleCosts\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\VehicleCosts\Models\VehicleJob;
use App\Modules\VehicleCosts\Support\VehicleJobs;
use App\Modules\Vehicles\Support\Vehicles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M37.05 Two repairs of the first vehicle of the demo business, the same part twice. Called by TransportDemoSeeder. Added by hand (batch 24). */
final class VehicleCostDemoSeeder
{
    public static function fill(Business $business): void
    {
        $vehicle = Vehicles::query($business)->orderBy('created_at')->orderBy('code')->first();

        if ($vehicle === null || VehicleJob::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        BusinessBooks::setUp($business);
        $cash = (string) Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');

        foreach ([[42, 'ব্রেক ধরছিল না, প্যাড বদল', 20000, 60000, 'now'], [2, 'ব্রেকে আওয়াজ, আবার প্যাড বদল', 20000, 65000, 'due']] as [$ago, $title, $labour, $price, $pay]) {
            VehicleJobs::write($vehicle, [
                'form_key' => (string) Str::uuid(), 'done_on' => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString(), 'title' => $title, 'party_name' => 'মায়ের দোয়া অটো ওয়ার্কশপ', 'labour_paisa' => $labour,
                'bought' => [['name' => 'ব্রেক প্যাড', 'qty' => '2', 'amount_paisa' => $price]], 'pay' => $pay, 'payment_account_id' => $cash,
            ], (string) $business->owner_id);
        }
    }
}
