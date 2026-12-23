<?php

namespace App\Modules\PressOutside\Support;

use App\Models\Voucher;
use App\Modules\PressOutside\Models\PressOutsideBill;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M46.05 A bill of work done outside that is reversed on the general page: its rows wait for a bill again. Added by hand (batch 29). */
final class OutsideKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'press_outside') {
            return;
        }

        $bill = PressOutsideBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
        $bill && OutsideBills::lock($bill);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'press_outside' && OutsideBills::voucherGone($voucher);
    }
}
