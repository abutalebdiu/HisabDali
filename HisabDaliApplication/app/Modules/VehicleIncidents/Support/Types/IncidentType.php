<?php

namespace App\Modules\VehicleIncidents\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/** M37.06 What the three vouchers of an incident share: always a vehicle, and an account of their own. Added by hand (batch 24). */
abstract class IncidentType extends BaseVoucherType
{
    public function auditPrefix(): string
    {
        return 'transport.vehicle.'.$this->key();
    }

    protected function requireVehicle(Voucher $voucher): void
    {
        if ($voucher->asset_id === null) {
            throw new VoucherException('incident_vehicle', __('vehicle_incidents.errors.voucher_vehicle'));
        }
    }

    protected function requireAccount(Voucher $voucher, Collection $lines, string $code): void
    {
        if ($this->account($voucher, $this->ofKind($lines, VoucherLine::ACCOUNT)->first()->account_id)->code !== $code) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }
}
