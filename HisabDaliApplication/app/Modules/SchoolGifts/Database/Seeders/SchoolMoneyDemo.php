<?php

namespace App\Modules\SchoolGifts\Database\Seeders;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Labour\Support\WageBook;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\SchoolCosts\Support\Costs;
use App\Modules\SchoolGifts\Models\SchoolGift;
use App\Modules\SchoolGifts\Support\Gifts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * M73.04, M73.05 Demo rows of the demo school: a fund for the lillah
 * boarding, three gifts, four costs and two teachers with a month of pay.
 * Every name and sum is invented and marked নমুনা. Called by the demo seeder
 * of the school with the business open; safe to run again. Added by hand
 * (batch 43).
 */
final class SchoolMoneyDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $account = WageBook::defaultPaymentAccount(WageBook::paymentAccounts());

        if ($account === null || ! in_array('M73', $business->enabledModules(), true)) {
            return;
        }

        $today = CarbonImmutable::parse(CommunitySettings::today());
        $day = fn (int $ago) => $today->subDays($ago)->toDateString();

        if (! SchoolGift::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            $fund = Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', Fund::LILLAH)->first()
                ?? FundBook::add($business, ['name' => __('funds.kinds.lillah', [], 'bn'), 'kind' => Fund::LILLAH, 'note' => 'নমুনা তথ্য'], $userId);
            $lillah = (string) $fund->getKey();
            $give = fn (array $gift) => Gifts::take($business, $gift + ['account_id' => $account, 'words' => 'নমুনা', 'form_key' => (string) Str::uuid()], $userId);
            $give(['kind' => SchoolGift::GIFT, 'who' => 'new', 'name' => 'নমুনা: হাজী আব্দুল মালেক', 'again' => true, 'paisa' => 15000_00, 'day' => $day(40), 'fund_id' => $lillah]);
            $give(['kind' => SchoolGift::GIFT, 'who' => 'nameless', 'paisa' => 5000_00, 'day' => $day(21), 'fund_id' => $lillah]);
            $give(['kind' => SchoolGift::GIFT, 'who' => 'new', 'name' => 'নমুনা: সালেহা খাতুন', 'again' => true, 'paisa' => 20000_00, 'day' => $day(12), 'fund_id' => '']);
            $spend = fn (string $kind, int $taka, int $ago, string $words, ?string $from = null) => Costs::write($business, ['kind' => $kind, 'paisa' => $taka * 100, 'day' => $day($ago), 'pay' => 'now', 'account_id' => $account, 'fund_id' => $from, 'words' => 'নমুনা: '.$words, 'form_key' => (string) Str::uuid()], $userId);
            $spend('food', 6200, 18, 'চাল ২ বস্তা, ডাল', $lillah);
            $spend('food', 2400, 9, 'সবজি ও তেল', $lillah);
            $spend('power', 1850, 8, 'মাসের বিদ্যুৎ বিল');
            $spend('lesson', 2600, 5, 'পরীক্ষার খাতা ও প্রশ্ন ছাপা');
        }

        if (! MosquePay::own($business) || MosquePay::staff((string) $business->getKey())->exists()) {
            return;
        }

        $month = $today->startOfMonth()->subMonth();
        $people = [];

        foreach ([['নমুনা: মাওলানা শফিকুল ইসলাম', 'head', 14000], ['নমুনা: নাসরিন আক্তার', 'teacher', 9000]] as [$name, $post, $taka]) {
            $people[] = Staff::add($business, ['name' => $name, 'post' => $post, 'from' => $today->subYears(2)->startOfYear()->toDateString(), 'monthly' => $taka * 100, 'rate_from' => $today->subYears(2)->startOfYear()->toDateString(), 'pay_day' => 5, 'note' => 'নমুনা তথ্য'], $userId);
        }

        $rows = collect($people)->mapWithKeys(fn (MosqueStaff $s) => [(string) $s->getKey() => ['seen' => (int) Wages::reckon($s->load('rates'), $month->format('Y-m'))['pay']]])->all();
        Wages::write($business, $month->format('Y-m'), $rows, ['day' => $month->endOfMonth()->toDateString(), 'key' => (string) Str::uuid()], $userId);
        // One is paid in full, the other in part, so that something is still owed on the page.
        Pays::pay($business, [(string) $people[0]->getKey() => 14000_00, (string) $people[1]->getKey() => 5000_00], ['account_id' => $account, 'day' => $day(0), 'key' => (string) Str::uuid(), 'note' => 'নমুনা'], $userId);
    }
}
