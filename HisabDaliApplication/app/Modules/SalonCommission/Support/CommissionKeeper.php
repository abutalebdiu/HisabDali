<?php

namespace App\Modules\SalonCommission\Support;

use App\Models\Voucher;
use App\Modules\SalonCommission\Models\CommissionMonth;
use App\Modules\SalonCommission\Models\CommissionSheet;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M42.04 The voucher of a closed month goes only when the month is opened again; money given may be taken back from any page, the payment follows its voucher. Added by hand (batch 26). */
final class CommissionKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'salon_commission' && CommissionSheet::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereHas('monthRow', fn ($q) => $q->where('state', CommissionMonth::CLOSED))->exists()) {
            throw new VoucherException('month_first', __('salon_commission.errors.from_month'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void {}
}
