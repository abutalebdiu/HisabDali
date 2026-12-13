<?php

namespace App\Modules\CropUses\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Support\LotTracker;
use App\Modules\Lots\Support\VoucherLots;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M08.05 Voucher type crop_other_use (prefix OU), posting rule
 * crop_other_use.v1 (BR-M08.05-01). Added by hand (batch 8). One use kind
 * for every line (vouchers.meta.use_kind and voucher_lines.meta.use_kind,
 * the stand-in for voucher_lines.use_kind); the seed item of seed_kept in
 * voucher_lines.meta.seed_item_id, the lot in voucher_lines.meta.lot_id.
 *
 *   own_use         own_use_out          Dr 3020                           Cr 1210
 *   seed_kept       seed_keep_out + seed_keep_in (seed item, same cost)
 *                                        Dr 1200 (seed item's stock acct)  Cr 1210
 *   landlord_share  landlord_share_out   Dr 5175 (voucher cycle + plot)    Cr 1210
 *   donation        donation_out         Dr 5240 (each lot's cycle + plot) Cr 1210
 *   spoilage        damage_out           Dr 5230 (each lot's cycle + plot) Cr 1210
 *
 * The credit is the stock account of the item (1210 for produce). Amounts
 * come from the movements StockService costed; lines of one account and
 * dimensions are summed; a zero entry is not written.
 */
class CropUseType extends BaseVoucherType
{
    public function key(): string
    {
        return 'crop_other_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.crop_other_use') ?? 'OU');
    }

    public function postingRule(Voucher $voucher): string
    {
        return 'crop_other_use.v1';
    }

    public function auditPrefix(): string
    {
        return 'agri.harvest.other_use';
    }

    public function memo(Voucher $voucher): ?string
    {
        $kind = (string) $voucher->metaValue('use_kind');
        $note = trim((string) $voucher->notes);

        return mb_substr(__('crop_uses.memo', ['number' => (string) $voucher->number, 'use' => __('crop_uses.kinds.'.$kind, [], 'bn')], 'bn').($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, (int) CropUseSettings::get('max_lines')]]);
        $kind = (string) $voucher->metaValue('use_kind');

        if (! in_array($kind, CropUseSettings::kinds(), true)) {
            throw new VoucherException('use_kind', __('crop_uses.msg.kind_required'), ['field' => 'use_kind']);
        }

        if ($kind === 'landlord_share' && (! $voucher->operation_id || ! $voucher->party_id)) {
            throw new VoucherException('no_landlord', __('crop_uses.msg.no_landlord'), ['field' => 'operation_id']);
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('crop_uses.msg.bad_line'));
            }

            if ($kind === 'seed_kept' && ! data_get($line->meta, 'seed_item_id')) {
                throw new VoucherException('seed_item', __('crop_uses.msg.seed_item_required'));
            }
        }
    }

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        $kind = (string) $voucher->metaValue('use_kind');
        $movement = CropUseSettings::kind($kind)['movement'];
        $moves = [];

        foreach ($this->ofKind($lines, VoucherLine::ITEM) as $line) {
            $qtyBase = Num::parse((string) $line->qty_base, Num::QTY);
            $factor = Num::parse((string) ($line->factor ?? '1'), Num::FACTOR);

            $moves[] = [
                'item' => $line->item_id,
                'store' => $line->stock_location_id,
                'type' => $movement,
                'qty_base' => $qtyBase,
                'qty' => (string) $line->qty,
                'unit_id' => $line->unit_id,
                'factor' => $factor,
            ] + (class_exists(VoucherLots::class) ? VoucherLots::out($line) : []);

            if ($kind === 'seed_kept') {
                // Into the seed item at the cost the crop left at (FR-M08.05-08);
                // a seed item that keeps lots gets a new lot (new_lot_types).
                $moves[] = [
                    'item' => (string) data_get($line->meta, 'seed_item_id'),
                    'store' => $line->stock_location_id,
                    'type' => (string) CropUseSettings::get('seed_in_movement'),
                    'qty_base' => $qtyBase,
                    'qty' => Num::format($qtyBase, Num::QTY),
                    'unit_id' => null,
                    'factor' => 1000000,
                    'total_paisa' => (int) $line->amount_paisa,
                ];
            }
        }

        return $moves;
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $business = Business::query()->findOrFail($voucher->business_id);
        StockAccounts::ensureBooks($business);

        $kind = (string) $voucher->metaValue('use_kind');
        $def = CropUseSettings::kind($kind);
        $itemLines = $this->ofKind($lines, VoucherLine::ITEM)->values();
        $ids = $itemLines->pluck('item_id')->merge($itemLines->map(fn ($l) => data_get($l->meta, 'seed_item_id')))->filter()->unique()->all();
        $items = Item::withoutGlobalScope('business')->whereIn('id', $ids)->get()->keyBy('id');
        $movements = collect($voucher->getRelation('movements') ?? [])->values();
        $sums = [];
        $at = 0;

        $add = function (string $account, string $side, int $amount, ?string $operationId, ?string $assetId) use (&$sums) {
            if ($amount === 0) {
                return;
            }
            $key = $side.'|'.$account.'|'.$operationId.'|'.$assetId;
            $sums[$key] ??= ['account' => $account, $side => 0, 'operation_id' => $operationId, 'asset_id' => $assetId, 'party_id' => null];
            $sums[$key][$side] += $amount;
        };

        foreach ($itemLines as $line) {
            $item = $items[$line->item_id];
            $out = $movements[$at++] ?? null;
            $amount = $out ? abs((int) $out->total_cost_paisa) : (int) $line->amount_paisa;
            $credit = StockAccounts::stockAccount($business, $item);

            if ($kind === 'seed_kept') {
                $in = $movements[$at++] ?? null;
                $seed = $items[(string) data_get($line->meta, 'seed_item_id')] ?? null;
                $inAmount = $in ? abs((int) $in->total_cost_paisa) : $amount;
                $add($seed ? StockAccounts::stockAccount($business, $seed) : $def['account'], 'debit', $inAmount, null, null);
                $add($credit, 'credit', $amount, null, null);

                continue;
            }

            $add($credit, 'credit', $amount, null, null);

            if ($def['dims'] === 'voucher') {
                $add($def['account'], 'debit', $amount, $voucher->operation_id, $voucher->asset_id);
            } elseif ($def['dims'] === 'lot') {
                foreach (self::lotParts($out, $amount) as [$part, $operationId, $assetId]) {
                    $add($def['account'], 'debit', $part, $operationId, $assetId);
                }
            } else {
                $add($def['account'], 'debit', $amount, null, null);
            }
        }

        return array_values($sums);
    }

    /**
     * The cost of one out-movement split over the lots it took from
     * (FR-M08.05-05): [amount, the lot's cycle, that cycle's plot]; stock
     * without a lot, and a shortage, carry no dimension. The last part takes
     * the rounding rest, so the parts add up to $amount exactly.
     *
     * @return list<array{0: int, 1: ?string, 2: ?string}>
     */
    public static function lotParts(mixed $movement, int $amount): array
    {
        if ($movement === null || ! class_exists(LotTracker::class) || ! LotTracker::ready()) {
            return [[$amount, null, null]];
        }

        $total = abs(Num::parse((string) $movement->qty_base, Num::QTY));
        $allocs = LotTracker::allocationsOf([(string) $movement->id])->get((string) $movement->id, collect());

        if ($total === 0 || $allocs->isEmpty()) {
            return [[$amount, null, null]];
        }

        $parts = [];
        $given = 0;
        $plots = [];

        foreach ($allocs as $alloc) {
            $q = abs(Num::parse((string) $alloc->qty_base, Num::QTY));
            $part = Num::mulDiv($amount, $q, $total);
            $operationId = (! $alloc->shortage && $alloc->lot) ? $alloc->lot->operation_id : null;
            $assetId = null;

            if ($operationId) {
                $plots[$operationId] ??= Operation::withoutGlobalScope('business')->withTrashed()->whereKey($operationId)->value('asset_id');
                $assetId = $plots[$operationId];
            }

            $parts[] = [$part, $operationId ? (string) $operationId : null, $assetId ? (string) $assetId : null];
            $given += $part;
        }

        // Stock without a lot (the rest of the quantity) and the rounding rest.
        $rest = $amount - $given;
        if ($rest !== 0) {
            $allocated = array_sum(array_map(fn ($a) => abs(Num::parse((string) $a->qty_base, Num::QTY)), $allocs->all()));
            if ($allocated < $total) {
                $parts[] = [$rest, null, null];
            } else {
                $parts[count($parts) - 1][0] += $rest;
            }
        }

        return $parts;
    }
}
