<?php

namespace App\Modules\ClubYear\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubYear\Support\YearReports;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\YearClose\Support\FiscalYear;
use Carbon\CarbonImmutable;

/**
 * M51.04, M51.05 Local demo, called by ClubDemoSeeder: a fund for books of the
 * library with money of one donor and a cost, and a draft of the annual
 * report. Invented and marked নমুনা. Safe to run again. Added by hand (batch 32).
 */
final class ClubYearDemo
{
    public static function fill(Business $business, string $by): void
    {
        if (Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Dhaka');
        $first = $today->startOfMonth()->subMonth();
        $cash = (string) SalesBook::cashAccountId($business);
        $donor = PeopleList::query($business, People::DONOR)->first();
        $fund = FundBook::add($business, ['name' => 'নমুনা: পাঠাগারের বই', 'kind' => Fund::PURPOSE, 'what_for' => 'নমুনা: শিশুদের জন্য বই কেনা', 'donor_id' => $donor?->getKey(), 'until_on' => $today->addMonths(4)->toDateString(), 'target_paisa' => 10000_00], $by);
        $given = ['kind' => ClubGift::DONATION, 'paisa' => 6000_00, 'account_id' => $cash, 'fund_id' => (string) $fund->getKey(), 'day' => $first->addDays(2)->toDateString(), 'words' => 'নমুনা: বই কেনার জন্য'];
        Gifts::take($business, $given + ($donor === null ? ['who' => 'nameless'] : ['who' => 'known', 'party_id' => (string) $donor->getKey()]), $by);
        $head = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '5290')->value('id');
        CategoryVouchers::record($business, 'expense', ['voucher_date' => $first->addDays(9)->toDateString(), 'notes' => 'নমুনা: ২০টি বই', 'lines' => [['account_id' => $head, 'amount_paisa' => 2500_00]], 'payments' => [['account_id' => $cash, 'amount_paisa' => 2500_00]], 'fund_id' => (string) $fund->getKey()], $by);
        YearReports::save($business, FiscalYear::of($today->toDateString(), $business), ['did' => "নমুনা: শীতবস্ত্র বিতরণ শুরু হয়েছে।\nনমুনা: পাঠাগারে নতুন বই এসেছে।", 'plans' => 'নমুনা: পাঠাগারে সপ্তাহে দুই দিন পড়ার আসর।', 'thanks' => 'নমুনা: যাঁরা টাকা, জিনিস আর সময় দিয়েছেন, সবাইকে।'], $by);
    }
}
