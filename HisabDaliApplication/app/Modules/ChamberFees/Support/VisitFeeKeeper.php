<?php

namespace App\Modules\ChamberFees\Support;

use App\Models\Voucher;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M76.02 The voucher of a visit fee is taken back, from whatever page: the serial has no fee any more and can be taken anew. Added by hand (batch 44). */
final class VisitFeeKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'chamber_fee' && ChamberSettings::lock((string) $voucher->business_id);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        ($fee = VisitFees::ofVoucher($voucher)) !== null && VisitFees::undone($fee);
    }
}
