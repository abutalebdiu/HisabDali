<?php

namespace App\Modules\Vouchers\Support;

use App\Models\Voucher;

/**
 * M13.12 A module that keeps something next to its vouchers (a plan of
 * instalments and its days). Named in vouchers.keepers, it is asked before a
 * voucher is reversed, from whatever page or phone, and told afterwards, in
 * the same transaction. A keeper looks at vouchers of its own only. Added by
 * hand (batch 21).
 */
interface VoucherKeeper
{
    /** Refuse with a VoucherException, or lock what is kept. */
    public static function beforeReverse(Voucher $voucher): void;

    public static function afterReverse(Voucher $voucher): void;
}
