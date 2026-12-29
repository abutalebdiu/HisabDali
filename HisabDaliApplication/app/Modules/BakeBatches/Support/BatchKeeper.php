<?php

namespace App\Modules\BakeBatches\Support;

use App\Models\Voucher;
use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M67.02 A voucher of production reversed on the general page: its batch is crossed out too. Added by hand (batch 40). */
final class BatchKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'bake_run') {
            return;
        }

        $batch = BakeBatch::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
        $batch && Batches::lock($batch);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'bake_run' && Batches::voucherGone($voucher);
    }
}
