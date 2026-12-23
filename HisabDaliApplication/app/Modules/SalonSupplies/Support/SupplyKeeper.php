<?php

namespace App\Modules\SalonSupplies\Support;

use App\Models\Voucher;
use App\Modules\SalonSupplies\Models\SalonUseLine;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M42.05 The voucher of cosmetics used goes only with its row, or with the bill. Added by hand (batch 26). */
final class SupplyKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'salon_use' && SalonUseLine::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', 'taken')->exists()) {
            throw new VoucherException('use_first', __('salon_supplies.errors.from_use'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void {}
}
