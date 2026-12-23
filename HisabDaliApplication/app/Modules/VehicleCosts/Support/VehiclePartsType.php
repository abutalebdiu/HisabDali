<?php

namespace App\Modules\VehicleCosts\Support;

use App\Models\Asset;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * VP · vehicle_parts (vehicle_parts.v1, M37.05): parts out of the own stock
 * put into a vehicle. Stock and books move as in input_use (M06.03): each
 * line consume_out at the moving average; Dr the repair heading (meta
 * expense_code) with the vehicle / Cr the stock account of the item. Only
 * the vehicle takes the place of the crop cycle. Made and reversed only
 * through its repair (VehicleJobs). Added by hand (batch 24).
 */
final class VehiclePartsType extends InputUseType
{
    public function key(): string
    {
        return 'vehicle_parts';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.vehicle_parts') ?? 'VP');
    }

    public function auditPrefix(): string
    {
        return 'transport.vehicle.parts';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.vehicle_parts', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, (int) VehicleCostSettings::get('stock_rows')]]);

        if ($voucher->asset_id === null || ! Asset::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->ofType('vehicle')->whereKey($voucher->asset_id)->exists()) {
            throw new VoucherException('vehicle_required', __('vehicle_costs.errors.vehicle'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('vehicle_costs.errors.stock_line'));
            }
        }
    }
}
