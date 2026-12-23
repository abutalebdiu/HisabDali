<?php

namespace App\Modules\SalonServices\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M42: "রহিমা বিউটি পার্লার", a business of রহিম উদ্দিন with
 * services, a bridal package and three staff members. People, numbers and
 * prices are invented. Safe to run again: it stops when the business has
 * services. The other parts of the salon add their rows in run() with a
 * fill($business) of their own. Added by hand (batch 26).
 */
class SalonDemoSeeder extends Seeder
{
    public const BUSINESS = 'রহিমা বিউটি পার্লার';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'salon', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাজার রোড']);
        self::open($business);

        try {
            if (! SalonService::query()->exists()) {
                $this->services($business, (string) $owner->getKey());
                $this->staff($business, (string) $owner->getKey());
            }
            // Batch 26: the other parts of the salon add their fill($business) here, each safe to run again.
            \App\Modules\Appointments\Database\Seeders\AppointmentDemo::fill($business->fresh());
            // M42.04 and M42.05: rules of commission, and cosmetics before the bills that use them.
            \App\Modules\SalonCommission\Database\Seeders\SalonCommissionDemo::fill($business->fresh());
            \App\Modules\SalonSupplies\Database\Seeders\SalonSupplyDemo::fill($business->fresh());
            // M42.03, for customers of the visits.
            \App\Modules\SalonBills\Database\Seeders\SalonBillDemo::fill($business->fresh());
            // M42.06, after visits and bills.
            \App\Modules\SalonCustomers\Database\Seeders\SalonCustomerDemo::fill($business);
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo business, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    /** Open it as its owner. The caller closes it again (Auth::forgetUser, CurrentBusiness::clear). */
    public static function open(Business $business): void
    {
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $business->owner_id)->first());
        Auth::setUser(User::query()->findOrFail($business->owner_id));
    }

    private function services(Business $business, string $by): void
    {
        $made = [];

        // Bangla name, English name, kind, for whom, minutes, taka, "from".
        foreach ([
            ['চুল কাটা (নারী)', 'Hair cut (women)', 'hair', 'women', 40, 300, false],
            ['বাচ্চার চুল কাটা', 'Hair cut (children)', 'hair', 'children', 25, 150, false],
            ['চুল রং করা', 'Hair colour', 'hair', 'women', 90, 1200, true],
            ['হেয়ার স্পা', 'Hair spa', 'hair', 'women', 60, 800, false],
            ['ফেসিয়াল', 'Facial', 'face', 'women', 60, 1000, false],
            ['ভ্রু প্লাক', 'Eyebrow threading', 'face', 'women', 10, 60, false],
            ['ম্যানিকিউর', 'Manicure', 'nails', 'women', 40, 400, false],
            ['পেডিকিউর', 'Pedicure', 'nails', 'women', 45, 500, false],
            ['পার্টি মেকআপ', 'Party make-up', 'makeup', 'women', 60, 2000, true],
            ['হাতে মেহেদি', 'Henna on hands', 'henna', 'women', 60, 500, true],
        ] as $i => [$bn, $en, $kind, $for, $minutes, $taka, $from]) {
            $made[$bn] = (string) Services::save($business, null, ['name_bn' => $bn, 'name_en' => $en, 'kind' => $kind, 'for_whom' => $for, 'minutes' => $minutes, 'price_paisa' => $taka * 100, 'price_from' => $from, 'sort' => $i + 1], $by)->getKey();
        }

        Services::save($business, null, ['name_bn' => 'বউ সাজ', 'name_en' => 'Bridal package', 'kind' => 'bridal', 'for_whom' => 'women', 'minutes' => 240, 'price_paisa' => 1200000, 'price_from' => true, 'is_package' => true,
            'parts' => [$made['পার্টি মেকআপ'], $made['হাতে মেহেদি'], $made['ফেসিয়াল']], 'note' => 'নমুনা তথ্য'], $by);
    }

    private function staff(Business $business, string $by): void
    {
        $ids = fn (array $kinds) => Services::active($business)->filter(fn (SalonService $s) => in_array($s->kind, $kinds, true) && ! $s->is_package)->map(fn (SalonService $s) => (string) $s->getKey())->values()->all();
        $week = fn (int $free) => array_map(fn (int $day) => ['off' => $day === $free, 'from' => '10:00', 'to' => '18:00', 'break_from' => '13:30', 'break_to' => '14:15'], range(0, 6));

        Staff::create($business, ['name' => 'রহিমা বেগম', 'mobile' => '+8801911000611'], $by);
        // Not on Tuesday, and not on Sunday.
        Staff::create($business, ['name' => 'শিউলি আক্তার', 'mobile' => '+8801911000612', 'all_services' => false, 'services' => $ids(['hair', 'face', 'nails']), 'hours' => $week(2)], $by);
        Staff::create($business, ['name' => 'মুন্নি খাতুন', 'mobile' => '+8801911000613', 'all_services' => false, 'services' => $ids(['makeup', 'henna', 'face']), 'hours' => $week(0)], $by);
    }
}
