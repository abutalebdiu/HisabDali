<?php

namespace App\Modules\MfsFloats\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Cashbook\Support\CashbookSettings;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MfsFloats\Models\MfsDrawer;
use Illuminate\Support\Str;

/**
 * M65.01 The cash drawer of the counter: the main cash at the start, or
 * another cash account he chose. Its row is what every writer of the module
 * locks first, so two of them run one after the other. Added by hand
 * (batch 39).
 */
final class Drawer
{
    /** The drawer of the business; made with the main cash when there is none yet. */
    public static function of(Business|string $business, bool $lock = false): MfsDrawer
    {
        $id = $business instanceof Business ? (string) $business->getKey() : $business;
        $find = fn () => MfsDrawer::query()->withoutGlobalScope('business')->where('business_id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->with('account')->first();

        if ($drawer = $find()) {
            return $drawer;
        }

        $account = self::mainCash($business);
        MfsDrawer::query()->withoutGlobalScope('business')->insertOrIgnore(['id' => (string) Str::uuid7(), 'business_id' => $id, 'account_id' => $account->getKey(), 'created_at' => now(), 'updated_at' => now()]);

        return $find();
    }

    /** The cash account 1010; the books are made first for a business that has none yet. */
    private static function mainCash(Business|string $business): Account
    {
        SystemAccounts::ensure($business, '4994');
        $id = $business instanceof Business ? $business->getKey() : $business;

        return Account::withoutGlobalScope('business')->where('business_id', $id)->where('code', (string) CashbookSettings::get('main_cash'))->firstOrFail();
    }
}
