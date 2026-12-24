<?php

namespace App\Modules\CoopMembers\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\CoopLoans\Database\Seeders\CoopLoanDemo;
use App\Modules\CoopMembers\Models\CoopMember;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Groups;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\CoopSavings\Database\Seeders\CoopSavingDemo;
use App\Modules\Meetings\Database\Seeders\MeetingDemo;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Local demo for M49: "নমুনা সঞ্চয় সমিতি" of রহিম উদ্দিন, with members in two
 * groups, admission fees and shares; the savings are filled in by
 * CoopSavings. Every person, mobile and sum is invented and marked নমুনা.
 * Safe to run again. Added by hand (batch 30).
 */
class CoopDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা সঞ্চয় সমিতি';

    /** name, mobile, group, occupation, nominee and relation, shares, agreed to SMS */
    private const MEMBERS = [
        ['নমুনা: আব্দুর রশিদ', '+8801911000821', 0, 'মুদি দোকানদার', 'নমুনা: রাবেয়া খাতুন', 'স্ত্রী', 10, true], ['নমুনা: সেলিনা আক্তার', '+8801911000822', 0, 'দর্জি', 'নমুনা: সোহেল রানা', 'ছেলে', 5, true],
        ['নমুনা: মোঃ বাবুল মিয়া', '+8801911000823', 0, 'রিকশাচালক', 'নমুনা: শিউলি বেগম', 'স্ত্রী', 3, false], ['নমুনা: হালিমা বেগম', null, 1, 'গৃহিণী', 'নমুনা: মোঃ কাউসার', 'ছেলে', 5, false],
        ['নমুনা: মোঃ জাকির হোসেন', '+8801911000825', 1, 'কৃষক', 'নমুনা: জাহানারা', 'মা', 4, true], ['নমুনা: মোঃ রুবেল', '+8801911000826', 1, 'রাজমিস্ত্রি', null, null, 1, false],
    ];

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'cooperative', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাজার রোড']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Tables taken back and made again: the old demo people are still in M10, so nothing is filled twice.
            if (! CoopMember::query()->exists() && \App\Modules\CommunityPeople\Models\CommunityPerson::query()->exists()) {
                return;
            }

            CoopMember::query()->exists() || $this->people($business, (string) $owner->getKey());
            // Batch 30 (M49.02).
            CoopSavingDemo::fill($business, (string) $owner->getKey());
            // Batch 30 (M49.03).
            CoopLoanDemo::fill($business, (string) $owner->getKey());
            // Batch 31 (M49.06).
            MeetingDemo::fill($business, (string) $owner->getKey());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo association, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private function people(Business $business, string $by): void
    {
        $begin = CarbonImmutable::parse(CoopSettings::today())->subWeeks(10);
        CoopSettings::save($business, ['kind' => CoopSettings::UNREGISTERED, 'fee_paisa' => 50_00, 'share_prices' => [['from' => $begin->subYear()->toDateString(), 'paisa' => 100_00]], 'shares_least' => 1]);
        $groups = [Groups::save($business, null, 'নমুনা: বাজার দল', 5), Groups::save($business, null, 'নমুনা: উত্তর পাড়া', 1)];
        $cash = (string) SalesBook::cashAccountId($business);
        $first = null;

        foreach (self::MEMBERS as [$name, $mobile, $group, $work, $nominee, $relation, $shares, $sms]) {
            $party = Members::add($business, ['name' => $name, 'mobile' => $mobile, 'village' => 'সাভার', 'since' => $begin->toDateString(), 'note' => 'নমুনা তথ্য', 'occupation' => $work, 'nominee_name' => $nominee, 'nominee_relation' => $relation, 'nominee_share' => $nominee === null ? null : 'পুরোটা',
                'group_id' => (string) $groups[$group]->getKey(), 'introducer_id' => $first === null ? null : (string) $first->getKey(), 'sms_ok' => $sms], $by);
            $first ??= $party;
            Shares::take($business, $party, ['day' => $begin->toDateString(), 'account_id' => $cash, 'key' => (string) Str::uuid(), 'fee' => 50_00, 'count' => $shares, 'note' => 'নমুনা'], $by);
        }
    }
}
