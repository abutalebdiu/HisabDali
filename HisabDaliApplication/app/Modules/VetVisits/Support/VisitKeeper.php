<?php

namespace App\Modules\VetVisits\Support;

use App\Models\Voucher;
use App\Modules\VetVisits\Models\VetBill;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M78.02 A sale that is the bill of a visit is taken back, from whatever page: the visit waits for a bill again. Added by hand (batch 45). */
final class VisitKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void {}

    public static function afterReverse(Voucher $voucher): void
    {
        $bill = $voucher->voucher_type !== 'sale' ? null : VetBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('stands', true)->lockForUpdate()->first();
        $bill === null || VisitBills::undone($bill);
    }
}
