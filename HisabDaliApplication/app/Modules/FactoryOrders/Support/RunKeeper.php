<?php

namespace App\Modules\FactoryOrders\Support;

use App\Models\Voucher;
use App\Modules\FactoryOrders\Models\FactoryRun;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M70.02 A voucher of production reversed on the general page: its run is crossed out and its order follows. Added by hand (batch 41). */
final class RunKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'factory_run') {
            return;
        }

        $run = FactoryRun::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
        $run && FactoryRuns::lock($run);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'factory_run' && FactoryRuns::voucherGone($voucher);
    }
}
