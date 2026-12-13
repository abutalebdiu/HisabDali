<?php

namespace App\Modules\Lots\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Modules\Stock\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * M08.02 Lots made by harvests. Added by hand (batch 7). Called by
 * App\Modules\Harvests\Support\HarvestService (guarded by class_exists).
 *
 *  - lineFor(): the lot keys of a harvest's harvest_in line: a new lot
 *    (number LT-YY-SRV0-NNNN, source harvest, the cycle, grade and
 *    moisture copied from the harvest, FR-M08.02-02); for a correction
 *    ("ঠিক করুন") of a harvest of the same item, the old harvest's lot, so
 *    lot numbers and the sales already made from it stay right
 *    (FR-M08.02-07, BR-M08.02-04). Items that keep no lots get nothing.
 *  - afterCreate(): writes harvests.lot_id and, for a kept lot, moves its
 *    source, lot date, grade and moisture to the new harvest.
 *
 * Batch-3 harvests are one row per crop line, so "one lot per item of the
 * harvest" is one lot per harvest row; two rows of the same item get two
 * lots (stand-in until harvests move onto vouchers with several lines).
 */
final class HarvestLots
{
    /** @return array<string, mixed> extra keys for the StockService line */
    public static function lineFor(Business $business, Item $item, ?object $corrects, Operation $cycle, array $attributes): array
    {
        if (! LotTracker::ready() || ! LotTracker::tracks($item)) {
            return [];
        }

        if ($corrects && (string) $corrects->item_id === (string) $item->id && ($kept = self::lotOf($corrects))) {
            return ['lot_id' => $kept->id];
        }

        return ['new_lot' => [
            'source_type' => 'harvest',
            'operation_id' => $cycle->id,
            'attributes' => array_intersect_key($attributes, array_flip(['grade', 'moisture_pct'])),
        ]];
    }

    /** @param  list<StockMovement>  $rows */
    public static function afterCreate(Business $business, object $harvest, array $rows, ?object $corrects): void
    {
        if (! LotTracker::ready()) {
            return;
        }

        $lotId = null;
        foreach ($rows as $row) {
            if ($row->lot_id) {
                $lotId = (string) $row->lot_id;
                break;
            }
        }

        if ($lotId === null) {
            return;
        }

        DB::table('harvests')->where('id', $harvest->id)->update(['lot_id' => $lotId]);
        $harvest->lot_id = $lotId;

        $lot = Lot::withoutGlobalScope('business')->find($lotId);

        if ($lot && $corrects && (string) $lot->source_ref_id === (string) $corrects->id) {
            // FR-M08.02-07: the kept lot moves to the new harvest.
            $attrs = array_merge((array) $lot->getAttribute('attributes'), array_filter(
                array_intersect_key((array) ($harvest->attributes ?? []), array_flip(['grade', 'moisture_pct'])),
                fn ($v) => $v !== null && $v !== ''));
            $meta = (array) $lot->meta;
            $meta['kept_from'][] = (string) $corrects->number;

            $lot->forceFill([
                'source_ref_type' => $harvest->getMorphClass(),
                'source_ref_id' => (string) $harvest->id,
                'source_number' => (string) $harvest->number,
                'lot_date' => $harvest->harvested_on instanceof \DateTimeInterface ? $harvest->harvested_on->format('Y-m-d') : (string) $harvest->harvested_on,
                'attributes' => $attrs,
                'meta' => $meta,
            ])->save();
        }
    }

    /** The lot a harvest row made or kept. */
    public static function lotOf(object $harvest): ?Lot
    {
        $id = $harvest->lot_id ?? DB::table('harvests')->where('id', $harvest->id)->value('lot_id');

        return $id ? Lot::withoutGlobalScope('business')->find($id) : null;
    }
}
