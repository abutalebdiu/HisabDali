<?php

namespace App\Modules\ClubPeople\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubGifts\Support\Grants;
use App\Modules\ClubGifts\Support\Things;
use App\Modules\ClubPeople\Support\ClubDues;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\ClubYear\Database\Seeders\ClubYearDemo;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M51: "নমুনা ক্লাব ও পাঠাগার" of রহিম উদ্দিন, with members,
 * subscriptions, gifts, a grant and goods, a project and an event. Every
 * person, mobile and sum is invented and marked নমুনা. Nothing from abroad:
 * that part is shut. Safe to run again. Added by hand (batch 31).
 */
class ClubDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা ক্লাব ও পাঠাগার';

    /** name, mobile, kind, taka, freq, how many times paid */
    private const MEMBERS = [
        ['নমুনা: মোঃ কামরুল হাসান', '+8801911000841', 'general', 200, 'monthly', 4], ['নমুনা: শারমিন সুলতানা', '+8801911000842', 'general', 200, 'monthly', 5],
        ['নমুনা: মোঃ ইমরান', '+8801911000843', 'general', 200, 'monthly', 2], ['নমুনা: নাজমুল হক', null, 'donor', 2400, 'yearly', 1],
        ['নমুনা: ডা. রওশন আরা', '+8801911000845', 'life', 0, 'monthly', 0],
    ];

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'club', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার, কলেজ রোড']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            CommunityPerson::query()->exists() || $this->fill($business, (string) $owner->getKey());
            // M51.04, M51.05 (batch 32): a fund for one purpose and a draft annual report.
            ClubYearDemo::fill($business, (string) $owner->getKey());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo club, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private function fill(Business $business, string $by): void
    {
        $today = CarbonImmutable::parse(ClubSettings::today());
        $first = $today->startOfMonth()->subMonths(3);
        $cash = (string) SalesBook::cashAccountId($business);
        ClubSettings::save($business, ['due_paisa' => 200_00, 'due_freq' => 'monthly', 'fee_paisa' => 100_00]);
        $take = fn (Party $who, string $kind, int $taka, CarbonImmutable $day, array $more = []) => $day->lte($today) ? Gifts::take($business, $more + ['who' => 'known', 'party_id' => (string) $who->getKey(), 'kind' => $kind, 'paisa' => $taka * 100, 'account_id' => $cash, 'day' => $day->toDateString(), 'words' => 'নমুনা'], $by) : null;

        $project = Works::save($business, Works::PROGRAM, null, ['name' => 'নমুনা: শীতবস্ত্র বিতরণ', 'is_event' => false, 'place' => 'সাভার', 'budget_paisa' => 60000_00, 'starts_on' => $first->toDateString(), 'ends_on' => $first->addMonths(5)->toDateString(), 'notes' => 'নমুনা তথ্য', 'started' => true], $by);
        $event = Works::save($business, Works::PROGRAM, null, ['name' => 'নমুনা: বইমেলা ও সাংস্কৃতিক সন্ধ্যা', 'is_event' => true, 'place' => 'পাঠাগার মাঠ', 'budget_paisa' => 20000_00, 'starts_on' => $today->addDays(20)->toDateString(), 'ends_on' => $today->addDays(21)->toDateString(), 'notes' => 'নমুনা তথ্য'], $by);

        foreach (self::MEMBERS as [$name, $mobile, $kind, $taka, $freq, $paid]) {
            $member = People::add($business, People::MEMBER, ['name' => $name, 'mobile' => $mobile, 'village' => 'সাভার', 'since' => $first->toDateString(), 'note' => 'নমুনা তথ্য', 'member_kind' => $kind], $by);
            $take($member, ClubGift::ADMISSION, 100, $first);

            if ($taka > 0) {
                ClubDues::set($business, [(string) $member->getKey()], $taka * 100, $freq, $first->toDateString(), $by);

                for ($n = 0; $n < $paid; $n++) {
                    $take($member, ClubGift::SUBSCRIPTION, $taka, $first->addMonths(min($n, 3)));
                }
            }
        }

        $trader = People::add($business, People::DONOR, ['name' => 'নমুনা: সততা ট্রেডার্স', 'mobile' => '+8801911000851', 'village' => 'সাভার', 'since' => $first->toDateString(), 'show_name' => true], $by);
        $trust = People::add($business, People::DONOR, ['name' => 'নমুনা: আলোর পথ ফাউন্ডেশন', 'mobile' => null, 'village' => 'ঢাকা', 'since' => $first->toDateString()], $by);
        $take($trader, ClubGift::DONATION, 5000, $first->addDays(9));
        $take($trader, ClubGift::DONATION, 3000, $first->addMonths(2)->addDays(4), ['operation_id' => (string) $event->getKey()]);
        $grant = Grants::save($business, null, ['party_id' => (string) $trust->getKey(), 'name' => 'নমুনা: শীতবস্ত্রের অনুদান', 'agreed_on' => $first->addDays(5)->toDateString(), 'promised_paisa' => 50000_00, 'purpose' => 'নমুনা: শীতের কম্বল কেনা ও দেওয়া', 'operation_id' => (string) $project->getKey(), 'from_on' => $first->toDateString(), 'until_on' => $first->addMonths(5)->toDateString(),
            'parts' => [['day' => $first->addMonth()->toDateString(), 'paisa' => 30000_00], ['day' => $today->addMonth()->toDateString(), 'paisa' => 20000_00]], 'report_on' => $today->addMonths(3)->toDateString(), 'note' => 'নমুনা তথ্য'], $by);
        $take($trust, ClubGift::GRANT, 30000, $first->addMonth()->addDays(2), ['grant_id' => (string) $grant->getKey()]);
        Things::take($business, ['who' => 'known', 'party_id' => (string) $trader->getKey(), 'got_on' => $first->addMonths(2)->addDays(10)->min($today)->toDateString(), 'what' => 'নমুনা: কম্বল', 'how_much' => '৪০টি', 'worth_words' => 'আনুমানিক ১৬ হাজার টাকা', 'operation_id' => (string) $project->getKey()], $by);
    }
}
