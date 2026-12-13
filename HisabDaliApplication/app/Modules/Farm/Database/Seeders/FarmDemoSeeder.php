<?php

namespace App\Modules\Farm\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Farm\Support\LeaseTerms;
use App\Modules\Parties\Models\Party;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use App\Modules\Ledger\Support\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Demo farm for M05 / M33 / M34 (sample data from the SRS examples).
 *
 *   01711000001  রহিম উদ্দিন  also owns "রহিম খামার" (type farm, সাভার)
 *
 * Plots: PL-001 উত্তরের জমি (own, 33 শতাংশ), PL-002 পুকুর পাড়ের জমি (lease
 * from করিম মিয়া, 01/07/2026–30/06/2027, ৳12,000 a year in advance, next
 * 01/07/2027, BR-M05.03-02), PL-003 নদীর ধারের জমি (borga from হাসান আলী,
 * 50% of the main crop). Machines: MC-001 সেচ পাম্প, MC-002 পাওয়ার টিলার
 * (bought for ৳1,85,000, information only, BR-M33.01-04).
 *
 * Safe to run again: it stops when the farm already exists.
 */
class FarmDemoSeeder extends Seeder
{
    public const BUSINESS_NAME = 'রহিম খামার';

    public const OWNER_MOBILE = '01711000001';

    public const PASSWORD = 'hisab1234';

    public function run(): void
    {
        $owner = User::query()->firstOrCreate(['mobile' => '+88'.self::OWNER_MOBILE], [
            'name' => 'রহিম উদ্দিন',
            'password' => Hash::make(self::PASSWORD),
            'district' => 'dhaka',
            'upazila' => 'সাভার',
        ]);
        if (! $owner->mobile_verified_at) {
            $owner->forceFill(['mobile_verified_at' => now()])->save();
        }

        if (Business::query()->where('owner_id', $owner->getKey())->where('name', self::BUSINESS_NAME)->exists()) {
            return;
        }

        $business = BusinessSetup::create($owner, [
            'name' => self::BUSINESS_NAME,
            'type' => 'farm',
            'district' => 'dhaka',
            'upazila' => 'সাভার',
            'address' => 'গ্রাম কলমা, সাভার',
        ]);

        // M33 and M34 are on for the demo farm (M34 is optional for a farm).
        foreach (['M33', 'M34'] as $module) {
            BusinessModule::query()->updateOrCreate(
                ['business_id' => $business->getKey(), 'module' => $module],
                ['enabled' => true],
            );
        }

        // Farm facts (M05.01) beside what the business profile keeps.
        $business->forceFill(['settings' => [
            ...(array) ($business->settings ?? []),
            'farming_since' => 2008,
            'family_workers' => 3,
            'usual_market' => 'সাভার বাজার',
            'farm_note' => 'বোরো আর আমন ধান, শীতে সবজি',
        ]])->save();

        $membership = Membership::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first();
        CurrentBusiness::set($business, $membership);
        Auth::setUser($owner);

        $karim = $this->landlord('করিম মিয়া', '01811000201', 'কলমা');
        $hasan = $this->landlord('হাসান আলী', '01811000202', 'নদীর পাড়');

        AssetRegister::create('land', [
            'name' => 'উত্তরের জমি', 'ownership' => 'own',
            'area_value' => 33, 'area_unit' => 'decimal',
            'purchase_date' => '2015-03-10',
            'address' => 'কলমা মাঠ, উত্তর পাশে',
        ], [
            'land_class' => 'medium_high', 'soil_type' => 'loam', 'irrigation_source' => 'stw',
            'mouza' => 'কলমা', 'dag_no' => '১২৩', 'khatian_no' => '৪৫',
        ], $business);

        // A bigha only when this place has its value (PortalDemoSeeder: 33 শতাংশ in সাভার).
        $bigha = AreaUnits::factor('bigha', $business) !== null;
        $leased = AssetRegister::create('land', [
            'name' => 'পুকুর পাড়ের জমি', 'ownership' => 'lease', 'owner_party_id' => $karim->getKey(),
            'area_value' => $bigha ? 1 : 33, 'area_unit' => $bigha ? 'bigha' : 'decimal',
            'address' => 'পুকুরের পূর্ব পাড়',
        ], [
            'lease_from' => '2026-07-01', 'lease_to' => '2027-06-30', 'rent_timing' => 'advance',
            'terms_note' => 'প্রথম বছরের খাজনা আগেই দেওয়া হয়েছে',
            'land_class' => 'medium_low', 'irrigation_source' => 'pond',
        ], $business);

        if (LeaseTerms::available()) {
            LeaseTerms::save($leased, [
                'rent_amount_paisa' => Money::toPaisa('12000.00'),
                'rent_freq' => 'yearly',
                'next_due_on' => '2027-07-01',
                'remind_before_days' => 7,
            ]);
        }

        AssetRegister::create('land', [
            'name' => 'নদীর ধারের জমি', 'ownership' => 'borga', 'owner_party_id' => $hasan->getKey(),
            'area_value' => 50, 'area_unit' => 'decimal',
            'address' => 'বংশী নদীর ধারে',
        ], [
            'share_pct' => 50, 'share_applies_to' => 'main_only', 'landlord_pays' => ['fertilizer'],
            'terms_note' => 'অর্ধেক ধান মালিকের, খড় চাষির',
            'land_class' => 'low', 'irrigation_source' => 'surface',
        ], $business);

        AssetRegister::create('machine', [
            'name' => 'সেচ পাম্প', 'ownership' => 'own',
            'purchase_date' => '2022-01-15', 'purchase_cost_paisa' => Money::toPaisa('35000.00'),
        ], ['machine_kind' => 'pump', 'brand' => 'কিরলোস্কার', 'horsepower' => 5, 'pump_size_inch' => 3, 'rents_out' => true], $business);

        AssetRegister::create('machine', [
            'name' => 'পাওয়ার টিলার', 'ownership' => 'own',
            'purchase_date' => '2024-11-20', 'purchase_cost_paisa' => Money::toPaisa('185000.00'),
        ], ['machine_kind' => 'power_tiller', 'brand' => 'ডংফেং', 'horsepower' => 12, 'rents_out' => true], $business);

        Auth::forgetUser();
        CurrentBusiness::clear();
    }

    private function landlord(string $name, string $mobile, string $village): Party
    {
        $party = Party::query()->create(['name' => $name, 'mobile' => '+88'.$mobile, 'village' => $village]);
        $party->roles()->create(['role_key' => 'landlord']);

        return $party;
    }
}
