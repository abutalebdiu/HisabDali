<?php

namespace App\Modules\InputUse\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Support\VoucherLots;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M06.03 Voucher type input_use (prefix IU), posting rule input_use.v1
 * (BR-M06.03-01). Added by hand (batch 8). Made, replaced and reversed only
 * through its activity (InputUses), never from a form of its own.
 *
 *   each item line   consume_out −qty from its store (and lot), at the moving average
 *   each item line   Dr the heading of the item's category (meta expense_code), with the
 *                    voucher's operation (the cycle) and asset (the cycle's plot)
 *                    Cr the stock account of the item kind (1200 input, 1210 produce, 1220 other), no dimension
 *   lines with the same account and dimensions are summed; a zero entry is not written.
 *
 * The amounts come from the movements (the cost StockService took), so the
 * books always follow the stock. The lot a line names travels in
 * voucher_lines.meta.lot_id (the Lots stand-in for voucher_lines.lot_id).
 */
class InputUseType extends BaseVoucherType
{
    public function key(): string
    {
        return 'input_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.input_use') ?? 'IU');
    }

    public function auditPrefix(): string
    {
        return 'agri.crop_cycle.input_use';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('input_uses.memo', ['number' => (string) $voucher->number], 'bn').($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, (int) InputUseSettings::get('max_lines')]]);

        if (! $voucher->operation_id) {
            throw new VoucherException('operation_required', __('input_uses.msg.no_cycle'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('input_uses.msg.bad_line'));
            }
        }
    }

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        $moves = [];

        foreach ($this->ofKind($lines, VoucherLine::ITEM) as $line) {
            $moves[] = [
                'item' => $line->item_id,
                'store' => $line->stock_location_id,
                'type' => 'consume_out',
                'qty_base' => Num::parse((string) $line->qty_base, Num::QTY),
                'qty' => (string) $line->qty,
                'unit_id' => $line->unit_id,
                'factor' => Num::parse((string) ($line->factor ?? '1'), Num::FACTOR),
            ] + (class_exists(VoucherLots::class) ? VoucherLots::out($line) : []);
        }

        return $moves;
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $business = Business::query()->findOrFail($voucher->business_id);
        StockAccounts::ensureBooks($business);

        $itemLines = $this->ofKind($lines, VoucherLine::ITEM);
        $items = Item::withoutGlobalScope('business')->whereIn('id', $itemLines->pluck('item_id')->unique()->all())->get()->keyBy('id');
        $movements = collect($voucher->getRelation('movements') ?? [])->values();
        $sums = [];

        foreach ($itemLines->values() as $i => $line) {
            $item = $items[$line->item_id];
            $move = $movements[$i] ?? null;
            $amount = $move ? abs((int) $move->total_cost_paisa) : (int) $line->amount_paisa;

            if ($amount === 0) {
                continue;
            }

            $debit = (string) (data_get($line->meta, 'expense_code') ?: InputHeadings::code($business, $item));
            $credit = StockAccounts::stockAccount($business, $item);

            $dk = 'D|'.$debit;
            $sums[$dk] ??= ['account' => $debit, 'debit' => 0, 'operation_id' => $voucher->operation_id, 'asset_id' => $voucher->asset_id, 'party_id' => null];
            $sums[$dk]['debit'] += $amount;

            $ck = 'C|'.$credit;
            $sums[$ck] ??= ['account' => $credit, 'credit' => 0, 'operation_id' => null, 'asset_id' => null, 'party_id' => null];
            $sums[$ck]['credit'] += $amount;
        }

        return array_values($sums);
    }
}
