<?php

namespace App\Modules\SetOffs\Support;

use App\Models\Voucher;
use App\Modules\Loans\Support\Loans;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M57.06 A setting off taken back, from whatever page: every dadon on its lines is open again. Added by hand (batch 35). */
final class SetOffKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === SetOffs::TYPE) {
            // The person, then the loans, as SetOffs::write() does.
            SetOffs::hold((string) $voucher->business_id, (string) $voucher->party_id, SetOffs::operationsOf($voucher));
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === SetOffs::TYPE) {
            array_map(Loans::refreshForOperation(...), SetOffs::operationsOf($voucher));
        }
    }
}
