<?php

namespace App\Modules\QrCodes\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\Lots\Models\Lot;
use App\Modules\Lots\Models\LotSplit;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Support\Facades\DB;

/**
 * M35.03 Follows a lot back to where it was harvested: out of the bigger lot
 * it was split from, and, when it was bought from another business on
 * HisabDali (M17.06), into the lot that business sold.
 *
 * Another business's lot tells only what that business shows itself: it must
 * have a QR code of that lot (or of the lot it was split from) switched on
 * now, and only the fields that code shows go on. Without one the trail ends
 * there and says no more than that. Goods that came from several lots, or
 * partly from stock without a lot, are "mixed": nothing is guessed. Added by
 * hand (batch 18).
 */
final class LotTrail
{
    /** @param array<string, bool> $may what the asking code shows */
    public static function back(Lot $lot, array $may): LotOrigin
    {
        $grade = null;
        $splits = 0;
        $bought = false;
        $why = 'outside';

        for ($step = 0; $step < (int) QrSettings::get('trail_steps'); $step++) {
            $grade ??= $lot->grade();

            if ($parent = self::parent($lot)) {
                $lot = $parent;
                // How another business divides its lots is not told.
                $splits += $bought ? 0 : 1;

                continue;
            }

            if ($lot->isHarvestLot()) {
                return new LotOrigin($lot, $may, $bought, $splits, null, $grade);
            }

            [$from, $why] = self::soldAs($lot);

            if ($from === null) {
                break;
            }

            $agreed = self::agreed($from);
            $bought = true;

            if ($agreed === null) {
                $why = 'not_agreed';
                break;
            }

            // The first grade found stays only while the business that wrote it shows it.
            $may = array_map(fn (string $field) => $may[$field] && ($agreed[$field] ?? false), array_combine(array_keys($may), array_keys($may)));
            $lot = $from;
        }

        return new LotOrigin($lot, $may, $bought, $splits, $why, $bought ? null : $grade);
    }

    /** The bigger lot a part was taken from. */
    private static function parent(Lot $lot): ?Lot
    {
        $id = LotSplit::withoutGlobalScope('business')->where('business_id', $lot->business_id)->where('to_lot_id', $lot->getKey())
            ->where('lot_id', '!=', $lot->getKey())->where('status', LotSplit::POSTED)->value('lot_id');

        return $id === null ? null : Lot::withoutGlobalScope('business')->where('business_id', $lot->business_id)->find($id);
    }

    /**
     * The one lot another business sold these goods from.
     *
     * @return array{0: ?Lot, 1: string} the lot, or why there is none
     */
    private static function soldAs(Lot $lot): array
    {
        if ($lot->source_type !== 'purchase' || $lot->source_ref_id === null) {
            return [null, 'outside'];
        }

        $entry = BuyerEntry::query()->where('voucher_id', $lot->source_ref_id)->where('buyer_business_id', $lot->business_id)
            ->where('kind', BuyerEntry::PURCHASE)->where('state', BuyerEntry::WRITTEN)->first();
        $order = $entry === null ? null : SellerOrder::withoutGlobalScope('business')->with('lines')->find($entry->seller_order_id);

        if ($order === null || $order->sale_voucher_id === null) {
            return [null, 'outside'];
        }

        // A later purchase with the same batch number joins the lot: then it is no longer only this one.
        $papers = DB::table('lot_allocations as a')->join('stock_movements as m', 'm.id', '=', 'a.stock_movement_id')->where('a.lot_id', $lot->getKey())
            ->where('a.qty_base', '>', 0)->where('m.movement_type', 'purchase_in')->distinct()->count('m.source_id');

        if ($papers !== 1) {
            return [null, 'mixed'];
        }

        $mine = VoucherLine::withoutGlobalScope('business')->where('voucher_id', $entry->voucher_id)->where('item_id', $lot->item_id)->pluck('id')->map(strval(...))->all();
        $lines = array_keys(array_filter((array) $entry->line_map, fn ($line) => in_array((string) $line, $mine, true)));
        $items = $order->lines->whereIn('id', $lines)->pluck('item_id')->unique()->all();
        $moves = DB::table('stock_movements')->where('business_id', $order->business_id)->where('source_id', $order->sale_voucher_id)->where('movement_type', 'sale_out')->whereIn('item_id', $items);
        $parts = DB::table('lot_allocations')->whereIn('stock_movement_id', (clone $moves)->select('id'));
        $lots = (clone $parts)->distinct()->pluck('lot_id');

        if ($lots->isEmpty()) {
            return [null, 'outside'];
        }

        // Part of it from stock that no lot held.
        $rest = bccomp((string) (clone $moves)->sum('qty_base'), (string) (clone $parts)->sum('qty_base'), 3) !== 0;

        return $lots->count() > 1 || $rest ? [null, 'mixed'] : [Lot::withoutGlobalScope('business')->where('business_id', $order->business_id)->find($lots->first()), 'outside'];
    }

    /** What the other business shows of its lot now, or null when it shows nothing. @return array<string, bool>|null */
    private static function agreed(Lot $lot): ?array
    {
        $business = Business::query()->find($lot->business_id);

        if ($business === null || $business->status !== 'active' || ! QrCodes::moduleOn($business)) {
            return null;
        }

        for ($at = $lot, $step = 0; $at !== null && $step < (int) QrSettings::get('trail_steps'); $at = self::parent($at), $step++) {
            $code = QrCodes::current((string) $business->getKey(), QrCode::LOT, (string) $at->getKey());

            if ($code !== null) {
                return $code->isOn() && ! $at->isVoid() ? QrFields::of($code) : null;
            }
        }

        return null;
    }
}
