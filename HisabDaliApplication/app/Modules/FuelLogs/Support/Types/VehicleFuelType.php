<?php

namespace App\Modules\FuelLogs\Support\Types;

use App\Models\Asset;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * VF · vehicle_fuel (vehicle_fuel.v1, M40.02): fuel out of the own stock
 * into a vehicle. Stock and books move as in input_use (M06.03) and
 * vehicle_parts (M37.05): one line consume_out at the moving average; Dr the
 * fuel heading (meta expense_code) with the vehicle and the trip / Cr the
 * stock account of the item. Made and reversed only through its fill
 * (Fills). Added by hand (batch 25).
 */
final class VehicleFuelType extends InputUseType
{
    public function key(): string
    {
        return 'vehicle_fuel';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.vehicle_fuel') ?? 'VF');
    }

    public function auditPrefix(): string
    {
        return 'transport.fleet.stock_fuel';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.vehicle_fuel', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 1]]);

        if ($voucher->asset_id === null || ! Asset::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->ofType('vehicle')->whereKey($voucher->asset_id)->exists()) {
            throw new VoucherException('vehicle_required', __('fuel_logs.errors.vehicle'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('fuel_logs.errors.stock_line'));
            }
        }
    }
}
