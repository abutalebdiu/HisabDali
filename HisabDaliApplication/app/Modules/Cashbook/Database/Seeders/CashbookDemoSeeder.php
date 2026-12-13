<?php

namespace App\Modules\Cashbook\Database\Seeders;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Cashbook\Models\CashCount;
use App\Modules\Cashbook\Support\CashCounts;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Local demo for M13.02 on the demo farm "রহিম খামার": a bank account
 * "সোনালী ব্যাংক (সঞ্চয়)" (1021, number kept encrypted, last four shown)
 * and one cash count of নগদ টাকা that matched the book (nothing posted).
 *
 * Guarded: it does nothing unless the cash_counts table exists and some
 * active business has a land asset and a 1010 account. Run after
 * FarmDemoSeeder and LedgerDemoSeeder. Safe to run again: the account is
 * made only when its name is free, the count only when the farm has none.
 */
class CashbookDemoSeeder extends Seeder
{
    public function run(): void
    {
        $business = self::farm();

        if ($business === null || ! Schema::hasTable('cash_counts')) {
            $this->command?->warn('CashbookDemoSeeder: no demo farm or no cash_counts table; nothing seeded.');

            return;
        }

        $cash = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->first();
        if (! $cash) {
            $this->command?->warn('CashbookDemoSeeder: the farm has no cash account (1010); run LedgerDemoSeeder first.');

            return;
        }

        self::open($business);

        try {
            if (! MoneyAccounts::nameTaken($business, 'সোনালী ব্যাংক (সঞ্চয়)')) {
                MoneyAccounts::create($business, 'bank', 'সোনালী ব্যাংক (সঞ্চয়)', 'Sonali Bank (savings)', '0102034001234', (string) $business->owner_id);
            }

            if (! CashCount::withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
                $book = CashCounts::book($cash);
                if ($book >= 0) {
                    CashCounts::save($business, $cash, $book, $book, [], false, null, (string) $business->owner_id);
                }
            }
        } catch (\Throwable $e) {
            $this->command?->warn('CashbookDemoSeeder: skipped, '.$e->getMessage());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo farm: "রহিম খামার" when there, else the oldest active business with a land asset. */
    public static function farm(): ?Business
    {
        if (! Schema::hasTable('assets')) {
            return null;
        }

        $withLand = Asset::withoutGlobalScope('business')->where('asset_type', 'land')->distinct()->pluck('business_id')->all();
        if ($withLand === []) {
            return null;
        }

        $query = Business::query()->whereIn('id', $withLand)->where('status', 'active');

        return (clone $query)->where('name', 'রহিম খামার')->orderBy('created_at')->first()
            ?? $query->orderBy('created_at')->first();
    }

    /** Open the business as its owner. */
    public static function open(Business $business): void
    {
        $membership = Membership::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->where('user_id', $business->owner_id)->first();

        CurrentBusiness::set($business, $membership);
        if ($owner = User::query()->find($business->owner_id)) {
            Auth::setUser($owner);
        }
    }
}
