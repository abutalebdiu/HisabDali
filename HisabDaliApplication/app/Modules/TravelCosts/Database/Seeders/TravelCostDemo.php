<?php

namespace App\Modules\TravelCosts\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\TravelCosts\Support\Costs;
use App\Modules\TravelPackages\Models\TravelGroup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Local demo for M44.05, called by TravelDemoSeeder: planned and real costs of the Umrah group, one of them partly given back. Names and sums are invented. Safe to run again. Added by hand (batch 28). */
final class TravelCostDemo
{
    public static function fill(Business $business): void
    {
        $of = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
        $group = $of(TravelGroup::class)->where('state', TravelGroup::ACTIVE)->whereHas('package', fn ($q) => $q->withoutGlobalScope('business')->where('kind', 'umrah'))->orderBy('departs_on')->first();
        $cash = $of(Account::class)->where('code', '1010')->value('id');

        if ($group === null || $cash === null || $of(TravelCost::class)->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $add = fn (array $data) => Costs::add($group, $data + ['day' => $today, 'account_id' => (string) $cash, 'note' => 'নমুনা', 'form_key' => (string) Str::uuid()], $by);
        Costs::plan($group, ['tickets' => ['each_paisa' => 7000000, 'fixed_paisa' => 0], 'stay' => ['each_paisa' => 3500000, 'fixed_paisa' => 0], 'other' => ['each_paisa' => 1500000, 'fixed_paisa' => 2000000]]);
        $add(['kind' => 'tickets', 'what' => 'ঢাকা-জেদ্দা টিকিট', 'supplier_name' => 'নমুনা স্কাই টিকিটিং', 'people' => 4, 'each_paisa' => 6800000, 'paid_paisa' => 5000000]);
        $stay = $add(['kind' => 'stay', 'what' => 'মক্কার হোটেল', 'supplier_name' => 'নমুনা হোটেল এজেন্ট', 'total_paisa' => 12000000]);
        $add(['kind' => 'other', 'what' => 'ভিসা ফি', 'people' => 4, 'each_paisa' => 400000]);
        Costs::back($stay, 2000000, 0, null, $today, 'নমুনা: একটা রুম ফেরত', (string) Str::uuid(), $by);
    }
}
