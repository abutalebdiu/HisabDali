<?php

namespace App\Modules\HomeSavings\Support\Types;

use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\Vouchers\Support\VoucherException;

/** M52.03 What the two vouchers of a saving check alike. Added by hand (batch 32). */
final class SavingLines
{
    /** @throws VoucherException when the voucher does not belong to a saving */
    public static function mustBeSaving(Voucher $voucher): void
    {
        $is = $voucher->operation_id !== null && Operation::withoutGlobalScope('business')->where('business_id', $voucher->business_id)
            ->whereKey($voucher->operation_id)->where('operation_type', Operation::HOME_SAVING)->exists();

        if (! $is) {
            throw new VoucherException('home_saving_of', __('home_savings.errors.voucher'));
        }
    }
}
