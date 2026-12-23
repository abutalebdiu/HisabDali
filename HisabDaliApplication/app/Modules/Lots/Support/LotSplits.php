<?php

namespace App\Modules\Lots\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Models\LotSplit;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\StockService;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M08.02 Lot split and its reversal (FR-M08.02-10 … -12). Added by hand (batch 7).
 *
 * A split moves part of a harvest lot's balance in one store into a new
 * lot: one lot_splits paper (LA-YY-SRV0-NNNN), a new lot that copies the
 * old lot's source, crop cycle, lot date and expiry and gets its own
 * number, grade and moisture, and two movements through StockService:
 * transfer_out from the old lot (never re-picked) and transfer_in into
 * the new one, one transfer group, same unit cost, no ledger entry.
 * Online, a quantity at or above the lot's balance in that store is
 * refused (MSG-M08.02-04). The reversal is whole, with a reason; online it
 * is refused when the new lot no longer holds the quantity in that store;
 * the new lot then becomes void (never gave out) or depleted.
 */
final class LotSplits
{
    public static function split(
        Business $business, Lot $lot, StockLocation $store, string $qty, string $unitId,
        ?string $grade = null, ?string $moisture = null, ?string $notes = null,
        string $channel = Posting::ONLINE, ?string $userId = null, ?string $date = null,
    ): LotSplit {
        $userId ??= Auth::id();
        $date ??= CarbonImmutable::now('Asia/Dhaka')->toDateString();

        return DB::transaction(function () use ($business, $lot, $store, $qty, $unitId, $grade, $moisture, $notes, $channel, $userId, $date) {
            $lot = Lot::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($lot->id)->lockForUpdate()->firstOrFail();

            if (! $lot->isHarvestLot()) {
                throw new LotException(LotException::NOT_HARVEST_LOT);
            }
            if ($lot->isVoid()) {
                throw new LotException(LotException::LOT_VOID, ['lot' => $lot->lot_no]);
            }

            $item = Item::withoutGlobalScope('business')->findOrFail($lot->item_id);
            $factor = ItemUnits::factor($item, $business, $unitId, $date) ?? throw new LotException(LotException::UNIT, ['item' => $item->name]);
            $qtyMilli = Num::parse($qty, Num::QTY);
            $qtyBase = Num::toBase($qtyMilli, $factor);
            $balance = LotTracker::balance((string) $lot->id, (string) $store->id);

            if ($qtyBase <= 0 || ($channel === Posting::ONLINE && $qtyBase >= $balance)) {
                throw new LotException(LotException::SPLIT_WHOLE);
            }

            $attrs = (array) $lot->getAttribute('attributes');
            $newAttrs = array_filter([
                'grade' => blank($grade) ? ($attrs['grade'] ?? null) : $grade,
                'moisture_pct' => blank($moisture) ? ($attrs['moisture_pct'] ?? null) : (string) $moisture,
            ], fn ($v) => $v !== null && $v !== '');

            $split = new LotSplit;
            $split->forceFill([
                'business_id' => $business->getKey(),
                'number' => LotNumbers::next($business->getKey(), 'lot_splits', (string) LotSettings::get('split_prefix'), $date),
                'lot_id' => $lot->id,
                'to_lot_id' => $lot->id, // replaced below, once the new lot exists
                'item_id' => $item->id,
                'stock_location_id' => $store->id,
                'qty' => Num::format($qtyMilli, 3),
                'unit_id' => $unitId,
                'factor' => Num::format($factor, 6),
                'qty_base' => Num::format($qtyBase, 3),
                'split_on' => $date,
                'notes' => blank($notes) ? null : mb_substr(trim((string) $notes), 0, (int) LotSettings::get('split_notes_max')),
                'status' => LotSplit::POSTED,
                'created_by' => $userId,
            ]);
            $split->save();

            $new = new Lot;
            $new->forceFill([
                'business_id' => $business->getKey(),
                'item_id' => $item->id,
                'lot_no' => LotNumbers::next($business->getKey(), 'lots', (string) LotSettings::get('prefix'), $date, 'lot_no'),
                'lot_date' => $lot->lot_date->format('Y-m-d'),
                'expires_on' => $lot->expires_on?->format('Y-m-d'),
                'made_on' => $lot->made_on?->format('Y-m-d'),
                'source_type' => $lot->source_type,
                'source_ref_type' => $lot->source_ref_type,
                'source_ref_id' => $lot->source_ref_id,
                'source_number' => $lot->source_number,
                'operation_id' => $lot->operation_id,
                'party_id' => $lot->party_id,
                'attributes' => $newAttrs,
                'status' => Lot::OPEN,
                'meta' => ['split_from' => $lot->lot_no, 'split_id' => $split->id],
                'created_by' => $userId,
            ]);
            $new->save();
            $split->forceFill(['to_lot_id' => $new->id])->save();

            $group = (string) Str::uuid();
            $common = ['item' => $item, 'store' => $store, 'qty_base' => $qtyBase, 'qty' => Num::format($qtyMilli, 3), 'unit_id' => $unitId,
                'factor' => $factor, 'transfer_group_id' => $group];

            StockService::move($business, [
                $common + ['type' => 'transfer_out', 'lot_id' => $lot->id, 'no_repick' => true],
                $common + ['type' => 'transfer_in', 'lot_id' => $new->id],
            ], $split, $date, $split->notes ?? __('lots.split.memo', ['lot' => $lot->lot_no], 'bn'), operationId: $lot->operation_id, channel: $channel, userId: $userId);

            Audit::record('agri.harvest.lot.split', $split,
                summary: __('lots.harvest.split_done', ['qty' => StockQty::text($item, Num::format($qtyBase, 3), $business), 'lot_no' => $new->lot_no], 'bn'),
                meta: ['from_lot' => $lot->lot_no, 'to_lot' => $new->lot_no, 'store' => $store->name],
                business: $business);
            Audit::record('core.inventory.lot.created', $new,
                summary: __('lots.audit.created', ['lot' => $new->lot_no, 'item' => $item->name], 'bn'),
                meta: ['source_type' => 'split', 'split_id' => $split->id],
                business: $business);

            return $split->setRelation('toLot', $new->refresh());
        });
    }

    public static function reverse(LotSplit $split, string $reason, string $channel = Posting::ONLINE, ?string $userId = null): LotSplit
    {
        $userId ??= Auth::id();
        $reason = trim($reason);

        return DB::transaction(function () use ($split, $reason, $channel, $userId) {
            $split = LotSplit::withoutGlobalScope('business')->whereKey($split->id)->lockForUpdate()->firstOrFail();

            if ($split->isReversed()) {
                throw new LotException(LotException::ALREADY_REVERSED, ['number' => $split->number]);
            }

            $business = Business::findOrFail($split->business_id);
            $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();

            try {
                StockService::reverse($business, $split, $today, $reason, channel: $channel, userId: $userId);
            } catch (LotException $e) {
                if ($e->reason === LotException::LOT_SHORT) {
                    throw new LotException(LotException::SPLIT_SHORT, $e->values);
                }
                throw $e;
            }

            $split->forceFill([
                'status' => LotSplit::REVERSED,
                'reversed_on' => $today,
                'reversal_reason' => $reason,
                'reversed_by' => $userId,
                'reversed_at' => now(),
            ])->save();

            // The new lot: void when it never gave stock out, else it stays depleted (FR-M08.02 status flow).
            $new = Lot::withoutGlobalScope('business')->whereKey($split->to_lot_id)->lockForUpdate()->first();
            if ($new && ! $new->ever_out && (int) Num::parse((string) $new->qty_balance, Num::QTY) === 0 && ! $new->isVoid()) {
                $new->forceFill(['status' => Lot::VOID, 'voided_at' => now()])->save();
                Audit::record('core.inventory.lot.voided', $new,
                    summary: __('lots.audit.voided', ['lot' => $new->lot_no], 'bn'),
                    meta: ['split' => $split->number],
                    business: $business);
            }

            Audit::record('agri.harvest.lot.split_reversed', $split,
                summary: __('lots.split.reversed', ['number' => $split->number], 'bn'),
                meta: ['reason' => $reason],
                business: $business);

            return $split;
        });
    }
}
