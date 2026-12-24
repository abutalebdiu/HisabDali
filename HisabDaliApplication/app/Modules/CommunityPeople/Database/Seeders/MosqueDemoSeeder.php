<?php

namespace App\Modules\CommunityPeople\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Committees\Models\Committee;
use App\Modules\Committees\Support\Committees;
use App\Modules\Committees\Support\Seats;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityPeople\Support\People;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M48: "নমুনা জামে মসজিদ" of রহিম উদ্দিন, with members, donors,
 * a committee of now and one of before. Every person and mobile is invented
 * and marked নমুনা. Safe to run again. Added by hand (batch 29).
 */
class MosqueDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা জামে মসজিদ';

    /** name, mobile, area, years ago; the first ones sit in the committee. */
    private const MEMBERS = [
        ['নমুনা: হাজী আব্দুল মালেক', '+8801911000801', 'উত্তর পাড়া', 12], ['নমুনা: নুরুল হক', '+8801911000802', 'উত্তর পাড়া', 9], ['নমুনা: মোঃ সিরাজুল ইসলাম', '+8801911000803', 'দক্ষিণ পাড়া', 8],
        ['নমুনা: আবুল কাশেম', '+8801911000804', 'বাজার পাড়া', 8], ['নমুনা: মোঃ জসিম উদ্দিন', '+8801911000805', 'দক্ষিণ পাড়া', 5], ['নমুনা: ফজলুর রহমান', null, 'বাজার পাড়া', 3], ['নমুনা: মোঃ আলমগীর', '+8801911000807', 'উত্তর পাড়া', 1],
    ];

    /** name, mobile, area, may the name be shown */
    private const DONORS = [['নমুনা: আলহাজ্ব শফিকুর রহমান', '+8801911000811', 'ঢাকা', true], ['নমুনা: মোছাঃ রওশন আরা', '+8801911000812', 'উত্তর পাড়া', false], ['নমুনা: কবির হোসেন', null, 'দক্ষিণ পাড়া', false]];

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'mosque', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'সাভার বাজার রোড']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            CommunityPerson::query()->exists() || $this->people($business, (string) $owner->getKey());
            Committee::query()->exists() || $this->committees($business, (string) $owner->getKey());
            // Batch 30 (M48.05): the funds first, the donations go into them.
            \App\Modules\Funds\Database\Seeders\FundDemo::fill($business, (string) $owner->getKey());
            // Batch 30 (M48.02).
            \App\Modules\MosqueDonations\Database\Seeders\DonationDemo::fill($business, (string) $owner->getKey());
            // Batch 30 (M48.04).
            \App\Modules\MosqueCosts\Database\Seeders\MosqueCostDemo::fill($business, (string) $owner->getKey());
            // Batch 30 (M48.03, M48.07).
            \App\Modules\MosquePay\Database\Seeders\MosquePayDemo::fill($business, (string) $owner->getKey());
            \App\Modules\MosqueAssets\Database\Seeders\MosqueAssetsDemo::fill($business, (string) $owner->getKey());
            // Batch 30 (M48.06): last of all, when donations and costs are there.
            \App\Modules\MosquePublic\Database\Seeders\MosquePublicDemoSeeder::fill($business, (string) $owner->getKey());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo mosque, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private function people(Business $business, string $by): void
    {
        $today = CarbonImmutable::parse(CommunitySettings::today());

        foreach (self::MEMBERS as [$name, $mobile, $village, $years]) {
            People::add($business, People::MEMBER, ['name' => $name, 'mobile' => $mobile, 'village' => $village, 'since' => $today->subYears($years)->toDateString(), 'note' => 'নমুনা তথ্য'], $by);
        }

        foreach (self::DONORS as [$name, $mobile, $village, $show]) {
            People::add($business, People::DONOR, ['name' => $name, 'mobile' => $mobile, 'village' => $village, 'since' => $today->subYear()->toDateString(), 'note' => 'নমুনা তথ্য', 'show_name' => $show], $by);
        }
    }

    private function committees(Business $business, string $by): void
    {
        $today = CarbonImmutable::parse(CommunitySettings::today());
        $ids = CommunityPerson::query()->whereNotNull('number')->orderBy('number')->pluck('party_id');
        $begin = $today->subYear()->subMonths(2);
        $old = Committees::save($business, null, ['name' => 'নমুনা: আগের পরিচালনা কমিটি', 'kind' => 'managing', 'from_on' => $begin->subYears(3)->toDateString(), 'until_on' => $begin->toDateString(), 'approved_by' => 'মুসল্লিদের সভা'], $by);
        $this->fill($old, $ids->slice(1)->values()->all(), ['president', 'secretary', 'treasurer', 'member'], $by);
        $now = Committees::save($business, null, ['name' => 'নমুনা: পরিচালনা কমিটি', 'kind' => 'managing', 'from_on' => $begin->toDateString(), 'until_on' => $begin->addYears(3)->toDateString(), 'approved_by' => 'মুসল্লিদের সভা', 'end_old' => true, 'notes' => 'নমুনা তথ্য'], $by);
        $this->fill($now, $ids->all(), ['president', 'vice_president', 'secretary', 'treasurer', 'member', 'member'], $by);
        $build = Committees::save($business, null, ['name' => 'নমুনা: দোতলা নির্মাণ কমিটি', 'kind' => 'building', 'from_on' => $today->subMonths(3)->toDateString()], $by);
        $this->fill($build, $ids->slice(2)->values()->all(), ['president', 'treasurer', 'member'], $by);
    }

    /** @param list<string> $ids @param list<string> $posts */
    private function fill(Committee $committee, array $ids, array $posts, string $by): void
    {
        foreach ($posts as $i => $post) {
            isset($ids[$i]) && Seats::add($committee, ['party_id' => $ids[$i], 'post' => $post], $by);
        }
    }
}
