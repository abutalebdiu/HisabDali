<?php

namespace App\Modules\VehicleIncidents\Support;

use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Facades\DB;

/**
 * M37.06 Vouchers of incidents that are reversed, from whatever page. The
 * rows here read their state from the voucher, so nothing is to be changed;
 * but a cost stays while others bear more than what would be left, and the
 * driver hears that his part is taken back. Added by hand (batch 24).
 */
final class IncidentKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (! str_starts_with($voucher->voucher_type, 'incident_') || ($money = self::money($voucher)) === null) {
            return;
        }

        $row = Incidents::lock((string) $money->vehicle_incident_id);

        if ($money->kind !== VehicleIncidentMoney::COST || ! $money->counts()) {
            return;
        }

        $sums = IncidentMoney::of($row);

        if ($money->amount_paisa > $sums['own']) {
            throw new VoucherException('incident_share_first', __('vehicle_incidents.errors.share_first', ['amount' => Money::show($sums['share'] + $sums['back'])]), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'incident_share' && ($money = self::money($voucher)) !== null) {
            DB::afterCommit(fn () => DriverNews::share($money, false));
        }
    }

    private static function money(Voucher $voucher): ?VehicleIncidentMoney
    {
        return VehicleIncidentMoney::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
    }
}
