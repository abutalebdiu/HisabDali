<?php

namespace App\Modules\LaundryBills\Support;

use App\Models\Voucher;
use App\Modules\LaundryBills\Models\LaundryBill;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M43.05 A sale that is the bill of a laundry's order and is reversed, from whatever page: the order waits for a bill again (Bills::undone). An advance that was given back and is reversed stands for the customer again. Added by hand (batch 27). */
final class LaundryKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        // The money went back to the customer already: taken off a second time it would be owed.
        if ($voucher->voucher_type === 'collection' && collect((array) Voucher::query()->withoutGlobalScope('business')->find($voucher->getKey())?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['given_back']))) {
            throw new VoucherException('laundry_given_back', __('laundry_bills.errors.given_back'), ['field' => 'reason']);
        }

        self::bill($voucher);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'laundry_refund') {
            Bills::refundUndone($voucher);
        } elseif (($bill = self::bill($voucher)) !== null) {
            Bills::undone($bill);
        }
    }

    private static function bill(Voucher $voucher): ?LaundryBill
    {
        return $voucher->voucher_type !== 'sale' ? null : LaundryBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', LaundryBill::OPEN)->lockForUpdate()->first();
    }
}
