<?php

namespace App\Modules\TravelPackages\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\Parties\Models\Party;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Models\TravelPackage;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\TravelPackages\Support\Packages;
use App\Modules\Travellers\Models\Traveller;
use App\Modules\Travellers\Support\Travellers;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M44: "নূর ট্রাভেলস", a travel agency of রহিম উদ্দিন with
 * two packages, two groups and three travellers. People, passports, days and
 * prices are invented and marked নমুনা; no licence number is written. Safe
 * to run again. The other parts add their rows in run() with a
 * fill($business) of their own. Added by hand (batch 27).
 */
class TravelDemoSeeder extends Seeder
{
    public const BUSINESS = 'নূর ট্রাভেলস';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        // Migrations before this in the same run may have read the steps while there were none.
        StatusFlow::flush();
        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'travel', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাসস্ট্যান্ড']);
        self::open($business);

        try {
            if (! TravelPackage::query()->exists()) {
                $this->packages($business, (string) $owner->getKey());
                $this->travellers($business, (string) $owner->getKey());
            }
            // Batch 27: the other parts of the travel agency add their fill($business->fresh()) here, each safe to run again.
            // M44.03: bookings, instalments and money that came in.
            \App\Modules\TravelBookings\Database\Seeders\TravelBookingDemo::fill($business->fresh());
            // M44.04: a few air tickets.
            \App\Modules\AirTickets\Database\Seeders\AirTicketDemoSeeder::fill($business->fresh());
            // M44.05 (batch 28): planned and real costs of the groups.
            \App\Modules\TravelCosts\Database\Seeders\TravelCostDemo::fill($business->fresh());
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

    private function packages(Business $business, string $by): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka');
        $umrah = Packages::save($business, null, ['kind' => 'umrah', 'name' => 'নমুনা: ওমরাহ ১৪ দিন', 'days' => 14, 'nights' => 13, 'places' => 'মক্কা, মদিনা', 'includes' => "যাওয়া-আসার টিকিট\nহোটেল\nসকালের নাস্তা\nস্থানীয় গাড়ি", 'excludes' => "দুপুর ও রাতের খাবার\nব্যক্তিগত খরচ",
            'terms' => 'নমুনা: শর্ত এজেন্সি নিজে লিখবে।', 'active' => true] + Packages::usualPapers('umrah'), $by);
        $tour = Packages::save($business, null, ['kind' => 'tour', 'name' => 'নমুনা: কক্সবাজার ৩ দিন', 'days' => 3, 'nights' => 2, 'places' => 'কক্সবাজার', 'includes' => "এসি বাস\nহোটেল", 'excludes' => 'খাবার', 'active' => true, 'needs_passport' => false, 'needs_visa' => false, 'needs_vaccine' => false], $by);
        $group = Groups::create($umrah, ['name' => 'নমুনা: ওমরাহ গ্রুপ ১', 'departs_on' => $today->addDays(75)->toDateString(), 'returns_on' => $today->addDays(88)->toDateString(), 'seats' => 30, 'book_until' => $today->addDays(45)->toDateString(), 'booking_open' => true, 'prices' => [
            ['name' => '৪ জনের রুম', 'for_whom' => 'adult', 'takes_seat' => true, 'price_paisa' => 14500000], ['name' => '২ জনের রুম', 'for_whom' => 'adult', 'takes_seat' => true, 'price_paisa' => 17500000],
            ['name' => '৪ জনের রুম', 'for_whom' => 'child', 'takes_seat' => true, 'price_paisa' => 12000000], ['name' => null, 'for_whom' => 'infant', 'takes_seat' => false, 'price_paisa' => 3000000],
        ]], $by);
        Groups::move($group, TravelGroup::ACTIVE, $by);
        $sea = Groups::create($tour, ['name' => 'নমুনা: কক্সবাজার শুক্রবার', 'departs_on' => $today->addDays(20)->toDateString(), 'returns_on' => $today->addDays(22)->toDateString(), 'seats' => 40, 'booking_open' => true, 'gather_at' => $today->addDays(20)->setTime(21, 0)->utc(), 'gather_place' => 'নমুনা বাস কাউন্টার', 'prices' => [['name' => '২ জনের রুম', 'for_whom' => 'adult', 'takes_seat' => true, 'price_paisa' => 850000]]], $by);
        Groups::move($sea, TravelGroup::ACTIVE, $by);
    }

    private function travellers(Business $business, string $by): void
    {
        $party = new Party(['name' => 'আনোয়ার হোসেন (নমুনা)', 'mobile' => '+8801911000721']);
        $party->forceFill(['business_id' => $business->getKey()])->save();
        $party->roles()->create(['role_key' => 'customer']);
        $today = CarbonImmutable::now('Asia/Dhaka');

        foreach ([
            ['SAMPLE ANWAR HOSSAIN', 'আনোয়ার হোসেন (নমুনা)', null, '1978-03-12', 'X00000001', $today->addYears(4), $today->subYear()],
            ['SAMPLE RASHIDA BEGUM', 'রাশিদা বেগম (নমুনা)', 'স্ত্রী', '1984-08-01', 'X00000002', $today->addMonths(5), null],
            ['SAMPLE NOBO HOSSAIN', 'নব হোসেন (নমুনা)', 'ছেলে', $today->subYears(8)->toDateString(), null, null, null],
        ] as [$name, $bn, $relation, $born, $passport, $until, $vaccine]) {
            if (! Traveller::query()->where('name', $name)->exists()) {
                Travellers::save($business, null, ['party_id' => (string) $party->getKey(), 'relation' => $relation, 'name' => $name, 'name_bn' => $bn, 'birth_on' => $born, 'passport' => $passport, 'passport_until' => $until?->toDateString(), 'vaccine_kind' => $vaccine ? 'conjugate' : null, 'vaccine_on' => $vaccine?->toDateString()], $by);
            }
        }
    }
}
