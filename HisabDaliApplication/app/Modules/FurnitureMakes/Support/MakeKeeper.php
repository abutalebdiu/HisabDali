<?php

namespace App\Modules\FurnitureMakes\Support;

use App\Models\Voucher;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M71.02 A voucher of the workshop reversed on the general page: its entry is crossed out too. Added by hand (batch 42). */
final class MakeKeeper implements VoucherKeeper
{
    private const TYPES = ['furniture_run', 'furniture_use'];

    public static function beforeReverse(Voucher $voucher): void
    {
        $make = in_array($voucher->voucher_type, self::TYPES, true) ? Makes::ofVoucher($voucher) : null;
        $make && Makes::lock($make);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        in_array($voucher->voucher_type, self::TYPES, true) && Makes::voucherGone($voucher);
    }
}
