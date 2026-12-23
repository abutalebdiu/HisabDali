<?php

namespace App\Modules\ChargingGarage\Support;

use App\Models\Voucher;
use App\Modules\ChargingGarage\Models\ChargingBill;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M40.04 A charge_bill voucher that is reversed, from whatever page: the
 * night or the month it was for is taken back with it, so it can be written
 * again. Added by hand (batch 26).
 */
final class ChargingKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        // The vehicle and the row before the voucher, as when they are written.
        if (($row = self::rowOf($voucher)) !== null) {
            $row->charging_vehicle_id === null || ChargingVehicle::query()->withoutGlobalScope('business')->whereKey($row->charging_vehicle_id)->lockForUpdate()->first();
            $row->newQueryWithoutScopes()->whereKey($row->getKey())->lockForUpdate()->first();
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (($row = self::rowOf($voucher)) !== null && $row->undone_at === null) {
            $row->forceFill(['undone_at' => now(), 'undone_by' => $voucher->reversed_by, 'undo_reason' => mb_substr((string) $voucher->reversal_reason, 0, 250)])->save();
        }
    }

    /** The night or the month a voucher was made for. */
    public static function rowOf(Voucher $voucher): ChargingLog|ChargingBill|null
    {
        if ($voucher->voucher_type !== 'charge_bill') {
            return null;
        }

        return ChargingLog::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() ?? ChargingBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
    }
}
