<?php

namespace App\Modules\Tenants\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Properties\Models\RentHouse;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Properties\Support\Units;
use App\Modules\RentRepairs\Database\Seeders\RentRepairsDemo;
use App\Modules\Tenants\Support\Tenancies;
use App\Modules\Tenants\Support\TenantPapers;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M55.01: "নমুনা বাড়িওয়ালা" of রহিম উদ্দিন, two houses with
 * seven units, five tenants and one who left. Every person and mobile is
 * invented and marked নমুনা; the NID is 1234567890, which is nobody's. Safe
 * to run again. Added by hand (batch 33).
 */
class RentDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা বাড়িওয়ালা';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'landlord', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাজার রোড']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            RentHouse::query()->exists() || $this->fill($business, (string) $owner->getKey());

            // Batch 34: agreements and advances first, then what the other parts add.
            foreach (['App\\Modules\\RentTerms\\Database\\Seeders\\RentTermsDemo', 'App\\Modules\\RentBills\\Database\\Seeders\\RentBillsDemo'] as $more) {
                class_exists($more) && $more::fill($business, (string) $owner->getKey());
            }
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo landlord, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private function fill(Business $business, string $by): void
    {
        $today = CarbonImmutable::parse(RentSettings::today());
        $ago = fn (int $months) => $today->startOfMonth()->subMonths($months)->toDateString();
        $place = Houses::place($business);
        $building = Houses::add($business, ['name' => 'নমুনা শাপলা ভবন', 'kind' => 'building', 'floors' => 3, 'words' => 'নমুনা তথ্য'] + $place, $by);
        $shed = Houses::add($business, ['name' => 'নমুনা টিনশেড', 'kind' => 'tinshed', 'floors' => 1] + $place, $by);
        $units = [];

        foreach (['A1' => ['flat', 1, 850, 9000_00], 'A2' => ['flat', 1, 850, 9000_00], 'B1' => ['flat', 2, 900, 10000_00], 'B2' => ['flat', 2, 900, 10000_00], 'দোকান ১' => ['shop', 0, 180, 6000_00]] as $number => [$kind, $floor, $size, $rent]) {
            $units[$number] = Units::add($building, ['number' => (string) $number, 'kind' => $kind, 'floor' => $floor, 'sq_ft' => $size, 'rent' => $rent, 'use' => $number === 'B2' ? 'own' : 'free'], $by);
        }

        $units['রুম ১'] = Units::add($shed, ['number' => 'রুম ১', 'kind' => 'room', 'rent' => 3500_00], $by);
        $units['রুম ২'] = Units::add($shed, ['number' => 'রুম ২', 'kind' => 'room', 'rent' => 3500_00, 'shared' => true], $by);
        $gone = Tenancies::moveIn($units['A2'], ['name' => 'নমুনা: জাহানারা বেগম', 'mobile' => '+8801911000861', 'from' => $ago(20), 'people' => 5], $by);
        TenantPapers::save($business, $gone->party, ['nid' => '1234567890', 'emergency_name' => 'নমুনা: কামরুল', 'emergency_relation' => 'ভাই', 'emergency_mobile' => '+8801911000862'], [], [], $by);
        Tenancies::leave($gone, $today->subDays(100)->toDateString(), 'নমুনা: নিজের বাড়িতে গেছেন');

        foreach ([['A1', 'নমুনা: মোঃ সাইফুল ইসলাম', '+8801911000863', 14, 4], ['B1', 'নমুনা: তাহমিনা আক্তার', '+8801911000864', 8, 3], ['দোকান ১', 'নমুনা: পলাশ দে', '+8801911000865', 26, null], ['রুম ২', 'নমুনা: আরিফ হোসেন', '+8801911000866', 5, 1], ['রুম ২', 'নমুনা: শামীম রেজা', null, 3, 1]] as [$unit, $name, $mobile, $months, $people]) {
            Tenancies::moveIn($units[$unit], ['name' => $name, 'mobile' => $mobile, 'from' => $ago($months), 'people' => $people], $by);
        }

        // Batch 34 (M55.06): repairs, costs of a house, holding tax.
        class_exists(RentRepairsDemo::class) && RentRepairsDemo::fill($business, $by);
    }
}
