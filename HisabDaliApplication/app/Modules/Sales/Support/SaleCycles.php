<?php

namespace App\Modules\Sales\Support;

use Illuminate\Support\Facades\DB;

/**
 * Stand-in for lots (M09.03 is not built yet). The SRS takes a sale line's
 * crop cycle (operation_id) and plot (asset_id) from the lot the goods
 * leave (FR-M12.01-08). Until lots exist, a line takes the cycle and plot
 * of the newest posted harvest of that item into that store, so the crop
 * and plot profit still get the sale's income and cost. The user cannot
 * choose or change it (as in the SRS). Off with
 * config hisabdali.sales.cycle_from_last_harvest = false.
 */
final class SaleCycles
{
    /** @return array{operation_id: ?string, asset_id: ?string, harvest: ?string} */
    public static function for(string $businessId, string $itemId, ?string $storeId): array
    {
        $none = ['operation_id' => null, 'asset_id' => null, 'harvest' => null];

        if ($storeId === null || ! SalesSettings::get('cycle_from_last_harvest')) {
            return $none;
        }

        $row = DB::table('harvests')
            ->where('business_id', $businessId)->where('item_id', $itemId)->where('stock_location_id', $storeId)
            ->where('status', 'posted')
            ->orderByDesc('harvested_on')->orderByDesc('created_at')
            ->first(['operation_id', 'asset_id', 'number']);

        return $row
            ? ['operation_id' => $row->operation_id, 'asset_id' => $row->asset_id, 'harvest' => $row->number]
            : $none;
    }
}
