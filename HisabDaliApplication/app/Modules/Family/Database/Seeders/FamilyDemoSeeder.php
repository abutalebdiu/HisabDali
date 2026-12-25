<?php

namespace App\Modules\Family\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Family\Models\FamilyMark;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\Family\Support\Members;
use App\Modules\FamilyRemits\Support\Remits;
use App\Modules\FamilyRemits\Support\RemitUses;
use App\Modules\FamilySummary\Support\MonthWords;
use App\Modules\FamilyYear\Support\YearPlans;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo for M53: "নমুনা পরিবার" of রহিম উদ্দিন with his wife, a brother
 * and a son without a login, and the costs of a month: common ones, own ones,
 * one paid from the own pocket, money given. Every name and sum is invented
 * and marked নমুনা. Nobody gets a login or a message. Safe to run again. Added
 * by hand (batch 32). Batch 33: a budget of the year, money from abroad with
 * what it went to, and a word of the head.
 */
class FamilyDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা পরিবার';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'family', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);
        Access::flush();

        try {
            FamilyMark::query()->exists() || $this->fill($business, $owner);
            YearPlans::query($business)->exists() || $this->more($business, $owner);
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
            Access::flush();
        }
    }

    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    /** M53.03 to M53.05: a plan with three lines, two sums from abroad with uses, a word to all. */
    private function more(Business $business, User $owner): void
    {
        $by = (string) $owner->getKey();
        $rights = FamilyRights::mine();
        $account = fn (string $code) => (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');
        $today = CarbonImmutable::parse(Family::today());
        $son = Members::query($business)->where('relation', 'son')->value('id');
        $brother = Members::query($business)->where('relation', 'brother')->value('id');
        $line = fn (string $code, ?string $for, int $taka, array $months, string $words) => ['account_id' => $account($code), 'member_id' => $for, 'paisa' => $taka * 100, 'months' => $months, 'words' => $words];

        YearPlans::save($business, null, ['starts_on' => $today->startOfYear()->toDateString(), 'words' => 'নমুনা: বছরের শুরুতে ভেবে রাখা', 'lines' => [
            $line('5190', $son === null ? null : (string) $son, 36000, [1, 7], 'নমুনা: ভর্তি, বই ও বেতন'), $line('5170', null, 20000, [], 'নমুনা: ডাক্তার ও ওষুধ'), $line('5250', null, 45000, [3, 5], 'নমুনা: দুই ঈদ')]], $by);

        foreach ([[26, 30000, 750, ['member_id' => $brother === null ? null : (string) $brother, 'new_name' => $brother === null ? 'নমুনা: করিম' : null, 'country' => 'নমুনা দেশ', 'way' => 'bank', 'purposes' => [['name' => 'বাজার', 'paisa' => 12000_00], ['name' => 'স্কুলের খরচ', 'paisa' => 5000_00]]]],
            [9, 15000, null, ['new_name' => 'নমুনা: বিদেশের মামা', 'way' => 'wallet']]] as [$back, $taka, $more, $rest]) {
            Remits::record($business, $rights, $rest + ['day' => $today->subDays($back)->toDateString(), 'account' => $account('1020'), 'paisa' => $taka * 100, 'incentive_paisa' => $more === null ? null : $more * 100, 'member_id' => null, 'party_id' => null, 'new_name' => null, 'words' => 'নমুনা: সংসারের জন্য'], $by);
        }

        // The rent, the market of the month and the school were paid from it.
        RemitUses::tickMany($business, Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'expense')->where('status', Voucher::POSTED)->whereBetween('voucher_date', [$today->subDays(26)->toDateString(), $today->subDays(10)->toDateString()])->pluck('id')->map(strval(...))->all(), $by);
        MonthWords::save($business, $today->format('Y-m'), 'নমুনা: সবাই মিলে খরচ সামলে চলায় ধন্যবাদ।', $by);
    }

    private function fill(Business $business, User $owner): void
    {
        $by = (string) $owner->getKey();
        $head = (string) Members::head($business)->getKey();
        $add = fn (string $name, string $relation) => (string) Members::add($business, $owner, ['name' => $name, 'relation' => $relation])[0]->getKey();
        [$wife, $brother, $son] = [$add('নমুনা: সালমা', 'wife'), $add('নমুনা: করিম', 'brother'), $add('নমুনা: রাফি', 'son')];
        Family::saveShares($business, true, [$head => 2, $wife => 1, $brother => 1]);

        $rights = FamilyRights::mine();
        $account = fn (string $code) => (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');
        $today = CarbonImmutable::parse(Family::today());
        $day = fn (int $back) => $today->subDays($back)->toDateString();
        $cost = fn (int $back, string $head, int $taka, ?string $for, string $words, string $from = '1010', ?string $pocket = null) => FamilyCosts::cost($business, $rights, ['head' => $account($head), 'paisa' => $taka * 100, 'day' => $day($back), 'words' => $words, 'from' => $from === 'pocket' ? $from : $account($from), 'pocket_of' => $pocket, 'for' => $for], $by);

        CategoryVouchers::record($business, 'income', ['voucher_date' => $day(28), 'notes' => 'নমুনা: বেতন', 'lines' => [['account_id' => $account('4030'), 'amount_paisa' => 45000_00]], 'payments' => [['account_id' => $account('1020'), 'amount_paisa' => 45000_00]]], $by);

        foreach ([[$head, 20000, '1010', 27], [$wife, 6000, '1010', 26], [$brother, 5000, '1010', 25]] as [$who, $taka, $where, $back]) {
            FamilyCosts::give($business, $rights, ['account' => $account($where), 'paisa' => $taka * 100, 'day' => $day($back), 'words' => 'নমুনা: সংসার খরচ', 'by' => $who], $by);
        }

        $cost(24, '5100', 12000, null, 'নমুনা: বাসা ভাড়া', '1020');
        $cost(22, '5110', 1850, null, 'নমুনা: বিদ্যুৎ বিল');
        $cost(20, '5130', 4200, null, 'নমুনা: মাসের বাজার');
        $cost(12, '5130', 1650, null, 'নমুনা: মাছ ও সবজি');
        $cost(10, '5190', 2500, $son, 'নমুনা: স্কুলের বেতন');
        $cost(8, '5120', 900, $brother, 'নমুনা: যাতায়াত');
        $cost(5, '5170', 1200, $wife, 'নমুনা: ডাক্তার ও ওষুধ', 'pocket', $wife);
        $cost(2, '5130', 780, null, 'নমুনা: মেহমানের নাশতা', 'pocket', $brother);
    }
}
