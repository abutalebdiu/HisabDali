<?php

namespace App\Modules\DiagReagents\Support;

use App\Models\Voucher;
use App\Modules\DiagReagents\Models\ReagentUseLine;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M77.04 The voucher of reagents used goes only with its row, from the page of the use. Added by hand (batch 45). */
final class UseKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'diag_reagent' && ReagentUseLine::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', 'taken')->exists()) {
            throw new VoucherException('use_first', __('diag_reagents.errors.from_use'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void {}
}
