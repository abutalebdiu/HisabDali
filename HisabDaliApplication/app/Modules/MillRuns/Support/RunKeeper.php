<?php

namespace App\Modules\MillRuns\Support;

use App\Models\Voucher;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M61.01 A voucher of drying or milling reversed on the general page: its run is crossed out too. Added by hand (batch 37). */
final class RunKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'mill_run') {
            return;
        }

        $run = MillRun::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
        $run && Runs::lock($run);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'mill_run' && Runs::voucherGone($voucher);
    }
}
