<?php

namespace App\Modules\VehicleCosts\Support;

use App\Models\Voucher;
use App\Modules\VehicleCosts\Models\VehicleJob;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M37.05 A voucher of a repair goes only with the whole repair: money, parts, km and the planned service together. Added by hand (batch 24). */
final class JobKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (self::jobOf($voucher)?->isUndone() === false) {
            throw new VoucherException('repair_first', __('vehicle_costs.errors.from_repair'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void {}

    /** The repair behind a voucher, or null. */
    public static function jobOf(Voucher $voucher): ?VehicleJob
    {
        $column = ['expense' => 'expense_voucher_id', 'vehicle_parts' => 'parts_voucher_id'][$voucher->voucher_type] ?? null;

        return $column === null ? null : VehicleJob::query()->withoutGlobalScope('business')->where($column, $voucher->getKey())->first();
    }
}
