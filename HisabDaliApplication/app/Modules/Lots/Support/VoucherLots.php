<?php

namespace App\Modules\Lots\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\LotAllocation;
use App\Modules\Sales\Support\SaleCosts;
use App\Modules\Stock\Support\Num;

/**
 * M09.03 Lot keys of voucher lines, for the voucher types of Purchases and
 * Sales (called from their stockMoves(), guarded by class_exists). Added by
 * hand (batch 7). The voucher engine keeps only its own line fields, so the
 * lot a line names travels in voucher_lines.meta (lot_id, confirm_expired);
 * the movement it makes carries the lot (stock_movements.lot_id and
 * lot_allocations). Stand-in for voucher_lines.lot_id of the SRS.
 */
final class VoucherLots
{
    /**
     * Purchase line (M11.04): a new lot with the batch number and expiry the
     * form already takes (meta batch_no, expiry_date) and the supplier; the
     * same item with the same batch and expiry joins that lot (FR-M11.04-05).
     */
    public static function purchase(Voucher $voucher, mixed $line, Item $item): array
    {
        if (! LotTracker::ready() || ! LotTracker::tracks($item)) {
            return [];
        }

        if ($lotId = data_get($line, 'meta.lot_id')) {
            return ['lot_id' => (string) $lotId];
        }

        return ['new_lot' => array_filter([
            'lot_no' => data_get($line, 'meta.batch_no'),
            'expires_on' => data_get($line, 'meta.expiry_date'),
            'made_on' => data_get($line, 'meta.made_on'),
            'party_id' => $voucher->party_id,
            'source_type' => 'purchase',
            'source_number' => $voucher->number,
        ], fn ($v) => $v !== null && $v !== '')];
    }

    /** Out-line of a sale or a purchase return: the lot the line names, if any (else the pick order). */
    public static function out(mixed $line): array
    {
        if (! LotTracker::ready()) {
            return [];
        }

        $keys = [];

        if ($lotId = data_get($line, 'meta.lot_id')) {
            $keys['lot_id'] = (string) $lotId;
        } elseif (data_get($line, 'meta.no_lot')) {
            $keys['no_lot'] = true;
        }

        if (data_get($line, 'meta.confirm_expired')) {
            $keys['confirm_expired'] = true;
        }

        if ($why = data_get($line, 'meta.expired_note')) { // batch 37 (M60.04): feed that is out of date, sold knowingly
            $keys['expired_note'] = (string) $why;
        }

        return $keys;
    }

    /**
     * Sale return line (M12.03): back into the lot the sale took it from
     * (FR-M09.03-03); when the sale took from several lots, the one it took
     * the most from. A sale made before lots gives none (a new lot is made).
     */
    public static function saleReturn(Voucher $return, mixed $line): array
    {
        if (! LotTracker::ready()) {
            return [];
        }

        if ($lotId = data_get($line, 'meta.lot_id')) {
            return ['lot_id' => (string) $lotId];
        }

        $refLine = (string) data_get($line, 'ref_line_id');
        $sale = $return->ref_voucher_id ? Voucher::withoutGlobalScope('business')->find($return->ref_voucher_id) : null;

        if ($refLine === '' || ! $sale || ! class_exists(SaleCosts::class)) {
            return [];
        }

        $saleLines = VoucherLine::withoutGlobalScope('business')->where('voucher_id', $sale->getKey())->orderBy('line_no')->get();
        $matched = SaleCosts::match(SaleCosts::stocked($saleLines, true), SaleCosts::movements($sale, ['sale_out']));
        $movement = $matched[$refLine] ?? null;

        if (! $movement) {
            return [];
        }

        if ($movement->lot_id) {
            return ['lot_id' => (string) $movement->lot_id];
        }

        $best = LotAllocation::withoutGlobalScope('business')->where('stock_movement_id', $movement->id)->get()
            ->sortBy(fn ($a) => Num::parse((string) $a->qty_base, Num::QTY))->first();

        return $best ? ['lot_id' => (string) $best->lot_id] : [];
    }
}
