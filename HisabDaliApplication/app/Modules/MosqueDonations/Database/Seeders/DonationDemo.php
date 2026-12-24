<?php

namespace App\Modules\MosqueDonations\Database\Seeders;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosqueDonations\Support\DonationSettings;
use App\Modules\MosqueDonations\Support\Subscriptions;
use App\Modules\MosqueDonations\Support\Things;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use Carbon\CarbonImmutable;

/**
 * Local demo for M48.02: gifts, boxes, subscriptions and a gift in kind of
 * the demo mosque for some months. Every person is invented and every entry
 * says নমুনা. Called by MosqueDemoSeeder with the business open; safe to run
 * again. Added by hand (batch 30).
 */
final class DonationDemo
{
    public static function fill(Business $business, string $by): void
    {
        $cash = (string) array_key_first(Donations::accounts($business));

        if ($cash === '' || MosqueDonation::query()->exists() || DuePlans::of($business, DuePlans::SUBSCRIPTION)->isNotEmpty()) {
            return;
        }

        $today = CarbonImmutable::parse(DonationSettings::today());
        $first = $today->startOfMonth()->subMonths(3);
        $members = PeopleList::query($business, People::MEMBER)->limit(5)->get()->values();
        $donors = PeopleList::query($business, People::DONOR)->limit(3)->get()->values();
        DonationSettings::saveBoxes($business, ['নমুনা: জুমার দানবাক্স', 'নমুনা: মূল দরজার বাক্স']);
        $take = fn (Party $who, string $kind, int $taka, CarbonImmutable $day) => $day->lte($today) ? Donations::take($business, ['who' => 'known', 'party_id' => (string) $who->getKey(), 'kind' => $kind, 'paisa' => $taka * 100, 'account_id' => $cash, 'fund_id' => Donations::AUTO, 'day' => $day->toDateString(), 'words' => 'নমুনা', 'zakat_yes' => true], $by) : null;

        foreach ($members as $i => $member) {
            Subscriptions::start($business, ['who' => 'known', 'party_id' => (string) $member->getKey(), 'paisa' => [50000, 20000, 20000, 10000, 10000][$i], 'freq' => 'monthly', 'from' => $first->toDateString()], $by);

            // The first two are up to date, one has given ahead, the others a little later.
            for ($m = 0; $m < [4, 5, 3, 2, 0][$i]; $m++) {
                $take($member, MosqueDonation::SUBSCRIPTION, [500, 200, 200, 100, 100][$i], $first->addMonths(min($m, 3)));
            }
        }

        foreach ($donors as $i => $donor) {
            $take($donor, MosqueDonation::GIFT, [10000, 2000, 1000][$i], $first->addMonths($i)->addDays(8));
        }

        isset($donors[0]) && $take($donors[0], MosqueDonation::ZAKAT, 5000, $first->addMonths(2)->addDays(12));

        for ($friday = CarbonImmutable::parse(DonationSettings::lastFriday()), $n = 0; $friday->gte($first); $friday = $friday->subWeek(), $n++) {
            Donations::box($business, ['box' => 'নমুনা: জুমার দানবাক্স', 'paisa' => (2400 + ($n * 370) % 1500) * 100, 'counted_by' => ['নমুনা: নুরুল হক', 'নমুনা: আবুল কাশেম'], 'account_id' => $cash, 'day' => $friday->toDateString(), 'words' => 'নমুনা'], $by);
        }

        isset($donors[1]) && Things::take($business, ['who' => 'known', 'party_id' => (string) $donors[1]->getKey(), 'got_on' => $today->subDays(10)->toDateString(), 'what' => 'নমুনা: চাল', 'how_much' => '২ বস্তা', 'worth_words' => 'আনুমানিক ৬ হাজার টাকা', 'note' => 'ইফতারের জন্য'], $by);
    }
}
