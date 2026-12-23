<?php

namespace App\Modules\PressStock\Support;

use App\Models\Voucher;
use App\Modules\PressStock\Models\PressUse;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M46.04 A voucher of paper and ink reversed on the general page: its entry is crossed out too. Added by hand (batch 29). */
final class UseKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'press_use') {
            return;
        }

        $use = PressUse::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
        // The job, then the entry: the same order as PaperUse::undo().
        $use && PaperUse::lock($use);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'press_use' && PaperUse::voucherGone($voucher);
    }
}
