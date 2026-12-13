<?php

namespace App\Modules\Purchases\Database\Seeders;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Local demo purchases (M11) for "রহিম ট্রেডার্স" (PortalDemoSeeder):
 *  1. বাদল এন্টারপ্রাইজ: rice and sugar, a ৳200 discount, ৳300 van fare
 *     added to cost, ৳20,000 paid in cash, the rest due (memo 471);
 *  2. হারুন ট্রেডার্স: soybean oil, all on credit;
 *  3. a cash purchase of salt with no supplier;
 *  4. জামাল হক: urea, ৳2,000 paid by bKash, the rest due; then one bag
 *     returned (PR-…), taken off what is owed;
 *  5. a ৳5,000 cash payment to বাদল, noted against purchase 1.
 *
 * Run after PortalDemoSeeder, LedgerDemoSeeder and StockDemoSeeder. Safe to
 * run again: a business that already has purchases is left alone. Written
 * by hand (batch 4).
 */
class PurchaseDemoSeeder extends Seeder
{
    public function run(): void
    {
        $shop = Business::query()->where('name', 'রহিম ট্রেডার্স')->first();

        if (! $shop || $shop->status !== 'active') {
            $this->command?->warn('PurchaseDemoSeeder: রহিম ট্রেডার্স is missing or not active; no demo purchases.');

            return;
        }

        if (Voucher::withoutGlobalScope('business')->where('business_id', $shop->id)->where('voucher_type', 'purchase')->exists()) {
            return;
        }

        if (! Suppliers::accountId($shop, '1010')) {
            $this->command?->warn('PurchaseDemoSeeder: the shop has no chart of accounts; run LedgerDemoSeeder first.');

            return;
        }

        $owner = User::query()->where('mobile', '+8801711000001')->first();
        $membership = $owner ? Membership::withoutGlobalScope('business')->where('business_id', $shop->id)->where('user_id', $owner->id)->first() : null;

        if (! $membership) {
            return;
        }

        CurrentBusiness::set($shop, $membership);
        Auth::setUser($owner);

        try {
            $this->seed($shop, (string) $owner->id);
        } catch (\Throwable $e) {
            $this->command?->warn('PurchaseDemoSeeder: skipped, '.$e->getMessage());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private function seed(Business $shop, string $userId): void
    {
        $today = now('Asia/Dhaka')->toDateString();
        $day = fn (string $date) => min($date, $today);
        $item = fn (string $name) => Item::withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', $name)->value('id');
        $party = fn (string $name) => Party::withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', $name)->value('id');
        $store = fn (string $name) => StockLocation::withoutGlobalScope('business')->where('business_id', $shop->id)->where('name', $name)->value('id');
        $unit = fn (string $key) => (string) Unit::where('key', $key)->value('id');
        $cash = Suppliers::accountId($shop, '1010');
        $bkash = Suppliers::accountId($shop, '1030') ?? $cash;

        $badol = $party('বাদল এন্টারপ্রাইজ');
        $harun = $party('হারুন ট্রেডার্স');
        $jamal = $party('জামাল হক');

        // 1. Rice and sugar from বাদল: discount, van fare added to cost, part paid.
        $first = null;
        if ($badol && $item('মিনিকেট চাল') && $item('চিনি')) {
            $first = PurchaseBook::purchase($shop, [
                'voucher_date' => $day('2026-12-06'),
                'party_id' => $badol,
                'store_id' => $store('দোকান'),
                'supplier_memo_no' => '471',
                'discount' => '200',
                'lines' => [
                    ['item_id' => $item('মিনিকেট চাল'), 'qty' => '10', 'unit_id' => $unit('bag'), 'rate' => '3100'],
                    ['item_id' => $item('চিনি'), 'qty' => '2', 'unit_id' => $unit('bag'), 'rate' => '6000'],
                ],
                'charges' => [['description' => 'ভ্যান ভাড়া', 'amount' => '300', 'paid_from_account_id' => $cash, 'add_to_cost' => true]],
                'pay_mode' => 'part',
                'payments' => [['account_id' => $cash, 'amount' => '20000']],
                'notes' => 'মাসের চালান',
            ], $userId);
        }

        // 2. Soybean oil from হারুন, all on credit.
        if ($harun && $item('সয়াবিন তেল ৫ লিটার')) {
            PurchaseBook::purchase($shop, [
                'voucher_date' => $day('2026-12-08'),
                'party_id' => $harun,
                'lines' => [['item_id' => $item('সয়াবিন তেল ৫ লিটার'), 'qty' => '10', 'unit_id' => $unit('piece'), 'rate' => '820']],
                'pay_mode' => 'none',
            ], $userId);
        }

        // 3. Salt bought for cash at the market, no supplier.
        if ($item('লবণ ১ কেজি')) {
            PurchaseBook::purchase($shop, [
                'voucher_date' => $day('2026-12-09'),
                'lines' => [['item_id' => $item('লবণ ১ কেজি'), 'qty' => '20', 'unit_id' => $unit('piece'), 'rate' => '38']],
                'pay_mode' => 'full',
                'payments' => [['account_id' => $cash]],
            ], $userId);
        }

        // 4. Urea from জামাল, part paid by bKash; then one torn bag returned.
        if ($jamal && $item('ইউরিয়া সার')) {
            $urea = PurchaseBook::purchase($shop, [
                'voucher_date' => $day('2026-12-10'),
                'party_id' => $jamal,
                'store_id' => $store('হাটের গুদাম'),
                'lines' => [['item_id' => $item('ইউরিয়া সার'), 'qty' => '4', 'unit_id' => $unit('bag'), 'rate' => '1350']],
                'pay_mode' => 'part',
                'payments' => [['account_id' => $bkash, 'amount' => '2000']],
            ], $userId);

            $line = $urea->lines()->where('line_kind', VoucherLine::ITEM)->first();
            PurchaseBook::purchaseReturn($shop, $urea, [
                'voucher_date' => $day('2026-12-11'),
                'lines' => [$line->id => ['qty' => '1']],
                'reason' => 'একটি বস্তা ছেঁড়া ছিল',
            ], $userId);
        }

        // 5. ৳5,000 cash to বাদল, noted against purchase 1.
        if ($first) {
            PurchaseBook::payment($shop, [
                'party_id' => $badol,
                'voucher_date' => $day('2026-12-12'),
                'payments' => [['account_id' => $cash, 'amount' => '5000']],
                'purchase_ids' => [$first->id],
                'notes' => 'বাকির কিছু অংশ',
            ], $userId);
        }
    }
}
