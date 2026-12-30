<?php

namespace App\Modules\ServicePlans\Database\Seeders;

use App\Models\User;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServicePlans\Models\ServicePlan;
use App\Modules\ServicePlans\Support\ContractMoney;
use App\Modules\ServicePlans\Support\Contracts;
use App\Modules\ServicePlans\Support\Plans;
use App\Modules\ServiceProviders\Models\Provider;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Local demo for M81.16: an invented yearly package of "রহিম এসি সার্ভিস", a
 * contract that runs and is half paid, and one that waits for an answer, both
 * of the invented buyer +8801911000701. Runs after ServiceBookingDemoSeeder,
 * goes the way the pages go, safe to run again. Added by hand (batch 48).
 */
class ServicePlanDemoSeeder extends Seeder
{
    public function run(): void
    {
        $item = Catalog::find('ac-basic-service');
        $buyer = User::query()->where('mobile', '+8801911000701')->whereNotNull('mobile_verified_at')->first();
        $provider = Provider::query()->bookable()->whereHas('offers', fn ($q) => $q->where('is_on', true)->where('service_item_id', $item?->getKey()))->where('district', 'dhaka')->with(['business.owner', 'areas'])->orderBy('number')->first();

        if (! app()->environment('local', 'testing') || $item === null || $buyer === null || $provider === null || ServicePlan::query()->withoutGlobalScope('business')->where('business_id', $provider->business_id)->exists()) {
            return;
        }

        CurrentBusiness::clear();
        $owner = $provider->business->owner;
        $plan = Plans::save($provider->business, null, [
            'service_item_id' => (string) $item->getKey(), 'service_option_id' => null, 'name' => 'নমুনা: এসির সারা বছরের দেখাশোনা', 'work' => "ফিল্টার ও কয়েল ধোয়া\nপানির লাইন পরিষ্কার\nগ্যাসের চাপ দেখা", 'not_included' => 'গ্যাস ভরা, পার্টস',
            'months' => 12, 'visits' => 4, 'price_paisa' => 240000, 'tier_from' => 3, 'tier_paisa' => 210000, 'pay_parts' => 2, 'callouts' => 1, 'labour_bp' => 1000, 'parts_bp' => 0, 'state' => ServicePlan::ON,
        ], (string) $owner->getKey());
        $upazila = $provider->areas->firstWhere('district', 'dhaka')?->upazila ?? (string) $buyer->upazila;
        $ask = fn (array $units, int $paisa) => Contracts::ask($buyer, $plan, ['units' => $units, 'district' => 'dhaka', 'upazila' => $upazila, 'address' => 'নমুনা বাড়ি ১, নমুনা রোড', 'wish_month' => now('Asia/Dhaka')->startOfMonth()->toDateString(), 'seen' => $paisa, 'form_key' => (string) Str::uuid()]);
        $running = $ask(['বসার ঘর, দেড় টন', 'শোবার ঘর, ১ টন'], 480000);
        Contracts::accept((string) $provider->business_id, $running->number, $owner);
        ContractMoney::take((string) $provider->business_id, $running->number, ['amount_paisa' => 240000, 'method' => 'cash', 'taken_on' => now('Asia/Dhaka')->toDateString(), 'note' => 'নমুনা', 'form_key' => (string) Str::uuid()], $owner);
        $ask(['অফিস ঘর, ২ টন'], 240000);
        CurrentBusiness::clear();
    }
}
