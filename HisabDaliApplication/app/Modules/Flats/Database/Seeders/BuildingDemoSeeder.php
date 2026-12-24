<?php

namespace App\Modules\Flats\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\FlatCharges\Support\Taking;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatPeople;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Local demo for M50: "নমুনা ফ্ল্যাট মালিক সমিতি" of রহিম উদ্দিন, a house of
 * three floors with six flats, owners and tenants, a monthly charge, a part
 * of it for the reserve fund, a levy for the lift, and what was paid so far.
 * Every person, mobile and sum is invented and marked নমুনা. Safe to run
 * again. Added by hand (batch 31).
 */
class BuildingDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা ফ্ল্যাট মালিক সমিতি';

    /** number, floor, square feet, owner and mobile, tenant and mobile, agreed to SMS, months paid of three */
    private const FLATS = [
        ['A-1', 1, 1250, 'নমুনা: মোঃ মাহবুব আলম', '+8801911000841', null, null, true, 3], ['A-2', 1, 1100, 'নমুনা: ফারহানা ইয়াসমিন', '+8801911000842', 'নমুনা: মোঃ শফিকুর রহমান', '+8801911000843', true, 3],
        ['B-1', 2, 1250, 'নমুনা: দেবাশীষ সাহা', '+8801911000844', null, null, false, 2], ['B-2', 2, 1100, 'নমুনা: মোঃ মাহবুব আলম', '+8801911000841', 'নমুনা: রুমানা হক', null, false, 3],
        ['C-1', 3, 1250, 'নমুনা: হাজী আবদুল মান্নান', null, null, null, false, 1], ['C-2', 3, 1100, 'নমুনা: সাবিনা খানম', '+8801911000847', null, null, true, 3],
    ];

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'apartment', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাজার রোড']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Tables taken back and made again: the old demo people are still in M10, so nothing is filled twice.
            if (! Flat::query()->exists() && \App\Modules\CommunityPeople\Models\CommunityPerson::query()->exists()) {
                return;
            }

            Flat::query()->exists() || $this->flats($business, (string) $owner->getKey());
            // M50.03 to M50.05.
            \App\Modules\FlatCosts\Database\Seeders\FlatCostDemo::fill($business, (string) $owner->getKey());
            \App\Modules\FlatNotices\Database\Seeders\FlatNoticeDemo::fill($business, (string) $owner->getKey());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo building, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private function flats(Business $business, string $by): void
    {
        $month = CarbonImmutable::parse(FlatSettings::today())->startOfMonth();
        $begin = $month->subMonths(2);
        FlatSettings::save($business, ['last_day' => 10, 'bill_words' => 'নমুনা হিসাব। টাকা দিয়ে রসিদ নিন।']);
        $flats = $rows = $paid = [];

        foreach (self::FLATS as [$number, $floor, $size, $owner, $mobile, $tenant, $tenantMobile, $sms, $months]) {
            $flat = Flats::add($business, ['number' => $number, 'floor' => $floor, 'sq_ft' => $size, 'note' => 'নমুনা তথ্য'], $by);
            FlatPeople::moveIn($flat, 'owner', ['name' => $owner, 'mobile' => $mobile, 'from' => $begin->subYear()->toDateString(), 'sms_ok' => $sms], $by);
            $tenant === null || FlatPeople::moveIn($flat, 'tenant', ['name' => $tenant, 'mobile' => $tenantMobile, 'from' => $begin->toDateString(), 'sms_ok' => $sms, 'payer' => 'tenant'], $by);
            $flats[] = $flat;
            $rows[(string) $flat->getKey()] = ['charge' => 2500_00, 'reserve' => 500_00];
            $paid[(string) $flat->getKey()] = ['sum' => $months * 3000_00];
        }

        Rates::set($business, $rows, $begin->format('Y-m'), $by);
        $cash = (string) SalesBook::cashAccountId($business);
        Taking::take($business, $paid, ['account_id' => $cash, 'day' => $month->toDateString(), 'key' => (string) Str::uuid(), 'note' => 'নমুনা'], $by);
        Charges::extra($business, $flats, array_map(fn () => 1000_00, $rows), $month->toDateString(), 'নমুনা: লিফট মেরামত', null, $by);
        $first = (string) $flats[0]->getKey();
        Taking::take($business, [$first => ['sum' => 1000_00, 'only' => Charges::EXTRA]], ['account_id' => $cash, 'day' => $month->toDateString(), 'key' => (string) Str::uuid(), 'note' => 'নমুনা'], $by);
    }
}
