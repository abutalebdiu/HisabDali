<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Voucher;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M40.02 A voucher made with a fill goes only with the whole fill (km and
 * litres too). An expense written elsewhere and named by a fill can be taken
 * back as ever: the fill reads the state of the voucher and says that its
 * cost is missing. Added by hand (batch 25).
 */
final class FuelKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (self::fillOf($voucher)?->isUndone() === false) {
            throw new VoucherException('fuel_first', __('fuel_logs.errors.from_fill'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void {}

    /** The fill a voucher was made with, or null. */
    public static function fillOf(Voucher $voucher): ?FuelFill
    {
        return in_array($voucher->voucher_type, ['expense', 'vehicle_fuel'], true) ? FuelFill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('voucher_own', true)->first() : null;
    }
}
