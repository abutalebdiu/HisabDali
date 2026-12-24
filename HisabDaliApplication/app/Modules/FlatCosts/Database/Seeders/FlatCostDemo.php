<?php

namespace App\Modules\FlatCosts\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\FlatCosts\Support\BuildingCosts;
use App\Modules\FlatCosts\Support\FlatAsks;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * M50.03, M50.04 Local demo, called by BuildingDemoSeeder after the charges:
 * money of the committee before, the usual costs of three months, a big repair
 * partly paid by the reserve fund, and what the flats were asked for it. Sums
 * are invented and marked নমুনা. Safe to run again. Added by hand (batch 31).
 */
final class FlatCostDemo
{
    public static function fill(Business $business, string $by): void
    {
        if (Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'expense')->whereNotNull('meta->flat_cost')->exists()) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $month = $today->startOfMonth();
        $account = fn (string $code) => (string) Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');
        $cash = $account('1010');
        CategoryVouchers::record($business, 'income', ['voucher_date' => $month->subMonths(2)->toDateString(), 'notes' => 'নমুনা: আগের কমিটির কাছ থেকে বুঝে পাওয়া', 'lines' => [['account_id' => $account('4090'), 'amount_paisa' => 80000_00]], 'payments' => [['account_id' => $cash, 'amount_paisa' => 80000_00]], 'fund_id' => null], $by);
        $write = fn (string $kind, int $taka, CarbonImmutable $day, string $words, array $more = []) => $day->lte($today) ? BuildingCosts::record($business, $more + ['kind' => $kind, 'paisa' => $taka * 100, 'day' => $day->toDateString(), 'account_id' => $cash, 'fund_id' => null, 'words' => 'নমুনা: '.$words, 'form_key' => (string) Str::uuid()], $by) : null;

        for ($m = 0; $m < 3; $m++) {
            $first = $month->subMonths(2 - $m);
            BuildingCosts::hasPay($business) || $write('guard', 9000, $first->addDays(1), 'গার্ডের মাসের টাকা');
            $write('cleaning', 1200, $first->addDays(2), 'ঝাড়ু, ফিনাইল, ময়লা সরানো');
            $write('electricity', [4300, 3900, 3600][$m], $first->addDays(8), 'সিঁড়ি, পাম্প ও লিফটের বিল');
            $write('generator', [1500, 1100, 900][$m], $first->addDays(12), 'ডিজেল');
        }

        $reserve = FundBook::reserve($business, $by);
        $work = Works::save($business, Works::BUILDING, null, ['name' => 'নমুনা: পানির ট্যাংক মেরামত', 'fund_id' => (string) $reserve->getKey(), 'budget_paisa' => 45000_00, 'starts_on' => $month->toDateString(), 'ends_on' => $month->addMonths(2)->toDateString(), 'notes' => 'নমুনা তথ্য', 'started' => true, 'form_key' => (string) Str::uuid()], $by);

        // Only what the reserve can carry.
        if (Funds::money((string) $business->getKey(), (string) $reserve->getKey()) >= 5000_00) {
            $write('repair', 5000, $month, 'ট্যাংকের পাইপ ও মিস্ত্রি', ['work_id' => (string) $work->getKey(), 'fund_id' => (string) $reserve->getKey()]);
        }

        FlatAsks::ask($business, ['paisa' => 30000_00, 'way' => 'equal', 'title' => 'নমুনা: পানির ট্যাংক মেরামতের চাঁদা', 'day' => $month->toDateString(), 'work_id' => (string) $work->getKey(), 'fund_id' => (string) $reserve->getKey(), 'form_key' => (string) Str::uuid()], $by);
    }
}
