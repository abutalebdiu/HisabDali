<?php

namespace App\Modules\Funds\Support;

use App\Models\Voucher;
use App\Modules\Funds\Models\Fund;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M48.05 Any voucher that brought money into a fund and is taken back, from
 * whatever page: refused in words when the fund has spent it already. While a
 * voucher is being corrected the new one is waited for (Funds::correcting).
 * Added by hand (batch 30).
 */
final class FundKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        $ids = self::funds($voucher);

        // Two payments out of one fund wait for each other.
        $ids === [] || Fund::query()->withoutGlobalScope('business')->whereIn('id', $ids)->orderBy('id')->lock(Funds::LOCK)->get(['id']);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        foreach (self::funds($voucher) as $id) {
            Funds::stillHolds((string) $voucher->business_id, $id);
        }
    }

    /** @return list<string> */
    private static function funds(Voucher $voucher): array
    {
        return array_values(array_unique(array_filter([$voucher->fund_id, ...($voucher->voucher_type === 'fund_move' ? [$voucher->meta['from_fund'] ?? null, $voucher->meta['to_fund'] ?? null] : [])])));
    }
}
