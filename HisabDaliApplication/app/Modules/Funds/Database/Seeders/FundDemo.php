<?php

namespace App\Modules\Funds\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\FundMoves;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * M48.05 Local demo, called by MosqueDemoSeeder before the donations: a fund
 * for building with a target, one for zakat, and money of the committee
 * before. Sums are invented and marked নমুনা. Safe to run again. Added by
 * hand (batch 30).
 */
final class FundDemo
{
    public static function fill(Business $business, string $by): void
    {
        if (Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        SystemAccounts::ensure($business, FundMoves::ACCOUNT);
        $account = fn (string $code) => (string) Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');
        $first = CarbonImmutable::now('Asia/Dhaka')->startOfMonth()->subMonths(3);
        $building = FundBook::add($business, ['name' => 'নির্মাণ ফান্ড', 'kind' => Fund::BUILDING, 'target_paisa' => 500000_00, 'note' => 'নমুনা: দোতলা নির্মাণের জন্য', 'form_key' => (string) Str::uuid()], $by);
        FundBook::add($business, ['name' => 'যাকাত ফান্ড', 'kind' => Fund::ZAKAT, 'note' => 'নমুনা তথ্য', 'form_key' => (string) Str::uuid()], $by);
        CategoryVouchers::record($business, 'income', ['voucher_date' => $first->toDateString(), 'notes' => 'নমুনা: আগের কমিটির কাছ থেকে বুঝে পাওয়া', 'lines' => [['account_id' => $account('4090'), 'amount_paisa' => 150000_00]], 'payments' => [['account_id' => $account('1010'), 'amount_paisa' => 150000_00]], 'fund_id' => null], $by);
        FundMoves::move($business, null, (string) $building->getKey(), 120000_00, $first->toDateString(), 'নমুনা: হাতে থাকা নির্মাণের টাকা', $by);
    }
}
