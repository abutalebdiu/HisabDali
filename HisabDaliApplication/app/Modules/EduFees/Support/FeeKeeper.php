<?php

namespace App\Modules\EduFees\Support;

use App\Models\Voucher;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M73.02, M74.02 The voucher of a receipt is taken back, from whatever page:
 * its rows are owed again by themselves (they are read from the voucher),
 * only months ahead that nobody asked for otherwise go. Added by hand (batch 43).
 */
final class FeeKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        ($house = Houses::ofVoucher((string) $voucher->voucher_type)) !== null && Charges::lock((string) $voucher->business_id, $house);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        ($receipt = Receipts::ofVoucher($voucher)) !== null && Receipts::freed($receipt);
    }
}
