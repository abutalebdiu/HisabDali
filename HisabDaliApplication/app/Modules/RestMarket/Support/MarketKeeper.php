<?php

namespace App\Modules\RestMarket\Support;

use App\Models\Voucher;
use App\Modules\Funds\Support\Funds;
use App\Modules\RestMarket\Models\RestMarket;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Vouchers\Support\VoucherWatcher;
use Illuminate\Database\Eloquent\Builder;

/**
 * M82.04 The purchase and the expense of one market are one paper. Whichever
 * of them is taken back, from whatever page, the other one goes with it in the
 * same transaction, or neither does. Put right on its own page (the old one
 * goes, a new one comes), the new one takes its place and the other stays.
 * One look at an index for a purchase or an expense, nothing for any other
 * voucher. Added by hand (batch 46).
 */
final class MarketKeeper implements VoucherKeeper, VoucherWatcher
{
    private const COLUMN = ['purchase' => 'purchase_id', 'expense' => 'expense_id'];

    public static function beforeReverse(Voucher $voucher): void
    {
        // Two pages at once: the market first, so nobody waits for the other's voucher.
        self::of($voucher)?->lockForUpdate()->first(['id']);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (Funds::isCorrecting() || ($market = self::of($voucher)?->with(['purchase', 'expense'])->first()) === null) {
            return;
        }

        $other = $voucher->voucher_type === 'purchase' ? $market->expense : $market->purchase;
        $other?->isPosted() && Vouchers::reverse($other, (string) $voucher->reversal_reason, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
    }

    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        $old = $voucher->meta['corrects_voucher_id'] ?? $voucher->ref_voucher_id;

        if ($old === null || ! isset(self::COLUMN[$voucher->voucher_type])) {
            return;
        }

        $column = self::COLUMN[$voucher->voucher_type];
        RestMarket::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where($column, $old)->update([$column => $voucher->getKey(), 'updated_at' => now()] + ($column === 'purchase_id' ? ['day' => $voucher->voucher_date] : []));
    }

    /** @return Builder<RestMarket>|null */
    private static function of(Voucher $voucher): ?Builder
    {
        return isset(self::COLUMN[$voucher->voucher_type]) ? RestMarket::query()->withoutGlobalScope('business')->where(self::COLUMN[$voucher->voucher_type], $voucher->getKey()) : null;
    }
}
