<?php

namespace App\Modules\Depreciation\Database\Seeders;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Support\Books;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * M33.05 Local demo: the pump and the power tiller of the demo farm
 * (FarmDemoSeeder) with their cost in the books, one in equal parts, one on
 * what is left. The rates are samples ("নমুনা"), not advice. Nothing is
 * posted for a period, so the page of it can be tried. Safe to run again.
 * Added by hand (batch 25).
 */
class DepreciationDemoSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['সেচ পাম্প' => ['method' => 'straight', 'life_months' => 120, 'residual_paisa' => 300000], 'পাওয়ার টিলার' => ['method' => 'reducing', 'rate_bp' => 1000]] as $name => $rule) {
            $asset = Asset::withoutGlobalScope('business')->active()->ofType('machine')->where('name', $name)->where('ownership', 'own')->whereNotNull('purchase_cost_paisa')->whereNotNull('purchase_date')->orderBy('created_at')->first();
            $business = $asset === null ? null : Business::query()->where('status', 'active')->find($asset->business_id);
            $owner = $business === null ? null : User::query()->find($business->owner_id);
            $member = $owner === null ? null : Membership::withoutGlobalScopes()->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first();

            if ($member === null || AssetBook::query()->withoutGlobalScope('business')->where('asset_id', $asset->getKey())->exists()) {
                continue;
            }

            CurrentBusiness::set($business, $member);
            Auth::setUser($owner);

            try {
                Books::open($business, $asset, $rule + ['form_key' => (string) Str::uuid(), 'way' => AssetBook::BEFORE, 'cost_paisa' => (int) $asset->purchase_cost_paisa, 'bought_on' => $asset->purchase_date->toDateString(),
                    'used_from' => $asset->purchase_date->toDateString(), 'note' => 'নমুনা', 'not_price' => true], (string) $owner->getKey());
            } catch (\Throwable $e) {
                $this->command?->warn('DepreciationDemoSeeder: skipped, '.$e->getMessage());
            } finally {
                Auth::forgetUser();
                CurrentBusiness::clear();
            }
        }
    }
}
