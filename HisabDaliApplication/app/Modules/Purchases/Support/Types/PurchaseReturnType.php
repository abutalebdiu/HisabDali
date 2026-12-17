<?php

namespace App\Modules\Purchases\Support\Types;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Purchases\Support\PurchaseDues;
use App\Modules\Purchases\Support\PurchaseMath;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Purchases\Support\PurchaseText;
use App\Modules\Stock\Support\CostMath;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vat\Support\VatLines;
use App\Modules\Vat\Support\VatSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M11.03 Purchase return (prefix PR), posting rule purchase_return.v1
 * (BR-M11.03-02 … -05). Always against one posted purchase
 * (ref_voucher_id), each item line pointing to a stocked line of it
 * (ref_line_id); payment lines are money back (refund).
 *
 *   due (total − refund)  Dr 2010 Payable with the supplier (taken off what is owed)
 *   each refund line      Dr its money account
 *   each returned item    Cr stock account by item kind, at the stock cost of the movement
 *   difference            Cr 5910 when the return value is above that cost, Dr 5910 when below
 *   input VAT given back  Cr 1150 (M13.18, batch 9; the VAT line or the VAT inside inclusive prices)
 *
 * Stand-in (reported): StockService costs every out-line at the moving
 * average and takes no cost from the caller, so the purchase_return_out
 * movement leaves at the average, not at the return value of
 * FR-M11.03-05. The gap between the two (for example the van fare share
 * of BR-M11.03-04) goes to 5910 in the same entry; when the item is
 * emptied, the movement takes the whole value left, so the residual of
 * BR-M11.03-03 is cleared the same way (FR-M11.03-06).
 */
class PurchaseReturnType extends BaseVoucherType
{
    public function key(): string
    {
        return 'purchase_return';
    }

    public function auditPrefix(): string
    {
        return 'core.purchase.return';
    }

    public function memo(Voucher $voucher): ?string
    {
        $original = $voucher->ref_voucher_id ? Voucher::withoutGlobalScope('business')->whereKey($voucher->ref_voucher_id)->value('number') : null;

        return mb_substr(__('purchase_returns.memo.voucher', ['number' => (string) $voucher->number, 'original' => (string) $original], 'bn'), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [
            VoucherLine::ITEM => [1, (int) PurchaseSettings::get('max_lines')],
            VoucherLine::PAYMENT => [0, PHP_INT_MAX],
            VoucherLine::ACCOUNT => [0, 1], // M13.18 the VAT line only (batch 9, added by hand)
        ]);

        // M13.18 (batch 9, added by hand): the account line can only be the input VAT line, Σ of the
        // VAT-exclusive VAT on the lines, and no line gives back more VAT than its purchase line had.
        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            if (! VatLines::isCarrier($line, 'input')) {
                throw new VoucherException('line_kind_not_allowed', __('vouchers.errors.line_kind_not_allowed'));
            }
        }
        VatLines::check(Business::query()->findOrFail($voucher->business_id), $lines, 'input', recompute: false);

        $original = $voucher->ref_voucher_id
            ? Voucher::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->ofType('purchase')->find($voucher->ref_voucher_id)
            : null;

        if (! $original) {
            throw new VoucherException('original_missing', __('purchase_returns.messages.original_missing'));
        }

        if (! $original->isPosted()) {
            throw new VoucherException('original_reversed', __('purchase_returns.messages.original_reversed', ['number' => $original->number]));
        }

        if ((string) $voucher->party_id !== (string) $original->party_id) {
            throw new VoucherException('party_mismatch', __('purchase_returns.messages.party_mismatch'));
        }

        $originalLines = $original->lines()->get()->keyBy('id');
        $left = PurchaseDues::returnable($original->setRelation('lines', $originalLines->values()));
        $asked = [];

        foreach ($this->ofKind($lines, VoucherLine::ITEM) as $line) {
            $ref = $originalLines[$line->ref_line_id] ?? null;

            if (! $ref || $ref->line_kind !== VoucherLine::ITEM || ! isset($left[$ref->id])) {
                throw new VoucherException('only_stocked', __('purchase_returns.messages.only_stocked'));
            }

            $q = Num::parse((string) $line->qty_base, Num::QTY);

            if ($q <= 0 || (string) $line->item_id !== (string) $ref->item_id || ! $line->stock_location_id) {
                throw new VoucherException('bad_line', __('purchase_returns.messages.bad_line'));
            }

            $asked[$ref->id] = ($asked[$ref->id] ?? 0) + $q;

            if (VatLines::vatOf($line) > VatLines::vatOf($ref)) {
                throw new VoucherException('bad_line', __('purchase_returns.messages.bad_line')); // M13.18 (batch 9)
            }

            if ($asked[$ref->id] > $left[$ref->id]['left']) {
                $item = Item::withoutGlobalScope('business')->find($ref->item_id);
                $unit = fn (int $milli) => PurchaseText::plain(Num::format($milli, 3));

                throw new VoucherException('return_exceeds', __('purchase_returns.messages.more_than_returnable', [
                    'item' => $item?->name,
                    'qty' => \App\Support\Display::number($unit($left[$ref->id]['left'])).' '.$item?->unitSymbol(),
                    'bought' => \App\Support\Display::number($unit($left[$ref->id]['bought'])),
                    'returned' => \App\Support\Display::number($unit($left[$ref->id]['returned'])),
                ]), ['field' => 'lines']);
            }
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }

        $this->requirePositive($this->ofKind($lines, VoucherLine::PAYMENT));

        $total = (int) $voucher->total_paisa;
        $paid = (int) $voucher->paid_paisa;

        if ($paid > $total) {
            throw new VoucherException('refund_above_total', __('purchase_returns.messages.refund_too_much', [
                'refund' => PurchaseText::money($paid), 'amount' => PurchaseText::money($total),
            ]), ['field' => 'refunds']);
        }

        if ($total - $paid > 0 && ! $voucher->party_id) {
            throw new VoucherException('refund_only', __('purchase_returns.messages.refund_only'), ['field' => 'settle_due']);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $business = Business::query()->find($voucher->business_id);
        StockAccounts::ensureBooks($business);

        $none = ['party_id' => null, 'operation_id' => null, 'asset_id' => null];
        $items = Item::withoutGlobalScope('business')->whereIn('id', $lines->pluck('item_id')->filter()->unique()->all())->get()->keyBy('id');
        $itemLines = $this->ofKind($lines, VoucherLine::ITEM);
        $costs = $this->lineCosts($voucher, $itemLines);
        $rows = [];

        $due = (int) $voucher->total_paisa - (int) $voucher->paid_paisa;

        if ($due > 0) {
            $rows[] = ['account' => PurchaseSettings::account('payable'), 'debit' => $due, 'party_id' => $voucher->party_id, 'operation_id' => null, 'asset_id' => null,
                'description' => mb_substr(__('purchase_returns.memo.due', ['number' => (string) $voucher->number], 'bn'), 0, 200)];
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa] + $none;
        }

        $value = 0;
        $cost = 0;
        $vatTotal = 0; // M13.18 (batch 9)

        foreach ($itemLines as $line) {
            $item = $items[$line->item_id];
            $lineCost = $costs[$line->line_no] ?? (int) $line->amount_paisa - VatLines::inclusiveVat($line);
            // M13.18 (batch 9, added by hand): VAT inside a VAT-inclusive price is not stock value.
            $value += (int) $line->amount_paisa - VatLines::inclusiveVat($line);
            $vatTotal += VatLines::vatOf($line);
            $cost += $lineCost;

            $rows[] = ['account' => StockAccounts::stockAccount($business, $item), 'credit' => $lineCost,
                'description' => PurchaseText::lineMemo('purchase_returns.memo.line', $item, $line)] + $none;
        }

        // M13.18 (batch 9, added by hand): the input VAT given back comes off 1150 (0 without VAT).
        if ($vatTotal > 0) {
            $rows[] = ['account' => VatSettings::account('input'), 'credit' => $vatTotal,
                'description' => mb_substr(__('vat.line.input_back', [], 'bn'), 0, 200)] + $none;
        }

        $diff = $value - $cost;

        if ($diff !== 0) {
            $rows[] = ['account' => PurchaseSettings::account('count_difference'), ($diff > 0 ? 'credit' : 'debit') => abs($diff),
                'description' => mb_substr(__('purchase_returns.memo.difference', ['number' => (string) $voucher->number], 'bn'), 0, 200)] + $none;
        }

        return $rows;
    }

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        $moves = [];

        foreach ($this->ofKind($lines, VoucherLine::ITEM) as $line) {
            $moves[] = [
                'item' => $line->item_id,
                'store' => $line->stock_location_id,
                'type' => 'purchase_return_out',
                'qty_base' => Num::parse((string) $line->qty_base, Num::QTY),
                'qty' => (string) $line->qty,
                'unit_id' => $line->unit_id,
                'factor' => Num::parse((string) ($line->factor ?? '1'), Num::FACTOR),
            ] + (class_exists($lots = \App\Modules\Lots\Support\VoucherLots::class) ? $lots::out($line) : []); // M09.03 lot (batch 7, added by hand)
        }

        return $moves;
    }

    /**
     * Stock cost of each returned line (line_no => paisa): from the
     * voucher's own purchase_return_out movements when stock has already
     * moved (split per item by return value), else worked out from
     * item_costs the way StockService will cost it.
     *
     * @return array<int, int>
     */
    private function lineCosts(Voucher $voucher, Collection $itemLines): array
    {
        $byItem = [];

        $movements = $voucher->exists
            ? ($voucher->relationLoaded('movements') ? $voucher->movements : $voucher->movements()->get())
            : collect();
        $movements = $movements->where('movement_type', 'purchase_return_out');

        if ($movements->isNotEmpty()) {
            foreach ($movements as $m) {
                $byItem[$m->item_id] = ($byItem[$m->item_id] ?? 0) + abs((int) $m->total_cost_paisa);
            }
        } else {
            $state = [];

            foreach ($itemLines as $line) {
                $itemId = (string) $line->item_id;

                if (! isset($state[$itemId])) {
                    $row = DB::table('item_costs')->where('item_id', $itemId)->first();
                    $state[$itemId] = [
                        'qty' => $row ? Num::parse((string) $row->qty_on_hand, Num::QTY) : 0,
                        'value' => $row ? (int) $row->value_paisa : 0,
                        'rate' => $row && $row->avg_unit_cost !== null ? Num::parse((string) $row->avg_unit_cost, Num::RATE) : null,
                    ];
                }

                $q = Num::parse((string) $line->qty_base, Num::QTY);
                $out = CostMath::outCost($state[$itemId]['qty'], $state[$itemId]['value'], $state[$itemId]['rate'], $q);
                $state[$itemId]['qty'] -= $q;
                $state[$itemId]['value'] -= $out;
                $byItem[$itemId] = ($byItem[$itemId] ?? 0) + $out;
            }
        }

        $out = [];

        foreach ($itemLines->groupBy('item_id') as $itemId => $group) {
            $weights = $group->mapWithKeys(fn ($l) => [$l->line_no => (int) $l->amount_paisa])->all();
            $out += PurchaseMath::share((int) ($byItem[$itemId] ?? 0), $weights);
        }

        return $out;
    }
}
