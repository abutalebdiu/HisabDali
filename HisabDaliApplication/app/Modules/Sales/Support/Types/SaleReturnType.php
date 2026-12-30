<?php

namespace App\Modules\Sales\Support\Types;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\LedgerLines;
use App\Modules\Sales\Support\SaleCosts;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vat\Support\VatLines;
use App\Modules\Vat\Support\VatSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M12.03 Sales return (type "sale_return", number SR-YY-SRV0-NNNN) against
 * one posted sale (ref_voucher_id), posted by rule sale_return.v1
 * (BR-M12.03-01):
 *
 *   Dr 4900 বিক্রি ফেরত (buyer; line's cycle)   value returned
 *   Cr each money account                     refund
 *   Cr 1100 পাওনা (buyer)                       the rest (comes off the due)
 *   Dr stock account / Cr 5010                goods back at the sale's cost
 *   Dr 2050 output VAT                        the sale's VAT given back (M13.18, batch 9)
 *
 * Each line names its sale line (ref_line_id) and copies its item, unit,
 * factor and rate; its quantity is at most what was sold minus what posted
 * returns took back (FR-M12.03-03, checked with the sale row locked); its
 * value is round₂(N × q ÷ Q) of the sale line's net amount N, and the
 * return that brings the line to Q takes the rest (FR-M12.03-04). Goods
 * come back through StockService (sale_return_in) at the unit cost of the
 * sale line's sale_out movement (FR-M12.03-05). A cash sale (no buyer) is
 * refunded in full (BR-M12.03-05).
 */
class SaleReturnType extends BaseVoucherType
{
    /** @var array<string, array<string, int>> sale id => [sale line id => unit cost], for this request */
    private static array $unitCosts = [];

    public function key(): string
    {
        return 'sale_return';
    }

    /** Audit events core.sales.sale_return.created / .reversed. */
    public function auditPrefix(): string
    {
        return 'core.sales.sale_return';
    }

    /**
     * Value of returning $q of a sale line (FR-M12.03-04).
     *
     * @param  int  $q  quantity returned now (thousandths of the entered unit)
     * @param  array{qty: int, amount: int}  $before  returned by earlier posted returns
     */
    public static function amountFor(VoucherLine $saleLine, int $q, array $before): int
    {
        $net = (int) $saleLine->amount_paisa - (int) $saleLine->discount_paisa;
        $sold = Num::parse((string) $saleLine->qty, Num::QTY);

        if ($sold <= 0 || $q <= 0) {
            return 0;
        }

        if ($before['qty'] + $q >= $sold) {
            return max(0, $net - $before['amount']);
        }

        // Batch 51: never more than is left of what was paid, however small the parts are.
        return min(max(0, $net - $before['amount']), Num::mulDiv($net, $q, $sold));
    }

    /**
     * What goes back into the store, in thousandths of the base unit. Batch 38
     * (M64.01): the return that closes a line takes the crumb with it that
     * rounding left (ItemUnits::crumb), so as much comes back as went out.
     *
     * @param  array{qty: int, base?: int}  $before
     */
    public static function baseFor(VoucherLine $saleLine, int $q, array $before): int
    {
        $factor = Num::parse((string) $saleLine->factor, Num::FACTOR);
        $base = Num::toBase($q, $factor);
        $rest = Num::parse((string) $saleLine->qty_base, Num::QTY) - ($before['base'] ?? 0);

        $base = min(\App\Modules\Stock\Support\ItemUnits::wholePieces($base, $factor, $saleLine->item), max($base, $rest)); // batch 46 (M83.03)

        return $before['qty'] + $q >= Num::parse((string) $saleLine->qty, Num::QTY) && $rest > 0 && abs($rest - $base) <= \App\Modules\Stock\Support\ItemUnits::crumb($factor) ? $rest : $base;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $sale = $voucher->ref_voucher_id
            ? Voucher::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('voucher_type', 'sale')
                ->lockForUpdate()->find($voucher->ref_voucher_id)
            : null;

        if (! $sale) {
            throw new VoucherException('required', __('sale_returns.errors.sale_required'));
        }
        if ($sale->status !== SalesBook::POSTED) {
            throw new VoucherException('INVALID_TRANSITION', __('sale_returns.errors.sale_reversed', ['number' => $sale->number]));
        }
        if ((string) $voucher->party_id !== (string) $sale->party_id) {
            throw new VoucherException('party', __('sale_returns.errors.party_mismatch'));
        }

        [$min, $max] = SalesSettings::range('return_reason');
        $reason = trim((string) (((array) $voucher->meta)['return_reason'] ?? ''));
        if (mb_strlen($reason) < $min || mb_strlen($reason) > $max) {
            throw new VoucherException('return_reason', __('sale_returns.errors.reason_length', ['min' => $min, 'max' => $max]));
        }

        $saleLines = SalesBook::lines($sale, 'item')->keyBy('id');
        $items = $lines->filter(fn ($l) => data_get($l, 'line_kind') === 'item')->values();

        if ($items->isEmpty()) {
            throw new VoucherException('required', __('sale_returns.errors.nothing_entered'));
        }

        $before = SalesBook::returned($saleLines->keys()->map(fn ($k) => (string) $k)->all());
        $seen = [];
        $total = 0;

        foreach ($items as $line) {
            $refId = (string) data_get($line, 'ref_line_id');
            /** @var VoucherLine|null $saleLine */
            $saleLine = $saleLines->get($refId);

            if (! $saleLine || isset($seen[$refId])) {
                throw new VoucherException('ref_line', __('sale_returns.errors.bad_line'));
            }
            $seen[$refId] = true;

            foreach (['item_id', 'unit_id'] as $col) {
                if ((string) data_get($line, $col) !== (string) $saleLine->{$col}) {
                    throw new VoucherException('ref_line', __('sale_returns.errors.bad_line'));
                }
            }
            if (Num::parse((string) data_get($line, 'factor'), Num::FACTOR) !== Num::parse((string) $saleLine->factor, Num::FACTOR)
                || (int) data_get($line, 'rate_paisa') !== (int) $saleLine->rate_paisa) {
                throw new VoucherException('ref_line', __('sale_returns.errors.bad_line'));
            }

            $q = Num::parse((string) data_get($line, 'qty'), Num::QTY);
            $sold = Num::parse((string) $saleLine->qty, Num::QTY);
            $done = $before[$refId] ?? ['qty' => 0, 'amount' => 0, 'base' => 0];
            $left = $sold - $done['qty'];

            if ($q <= 0 || $q > $left) {
                $item = Item::withoutGlobalScope('business')->find($saleLine->item_id);
                throw new VoucherException('returnable_qty', __('sale_returns.errors.over_returnable', [
                    'item' => $item?->name,
                    'qty' => Num::format(max(0, $left), 3),
                    'sold' => Num::format($sold, 3),
                    'returned' => Num::format($done['qty'], 3),
                ]));
            }

            if (self::baseFor($saleLine, $q, $done) !== Num::parse((string) data_get($line, 'qty_base'), Num::QTY)
                || self::amountFor($saleLine, $q, $done) !== (int) data_get($line, 'amount_paisa')) {
                throw new VoucherException('server_computed', __('sales.errors.server_computed'));
            }

            // A stocked sale line comes back into a store; a service line moves no stock.
            if ((bool) $saleLine->stock_location_id !== (bool) data_get($line, 'stock_location_id')) {
                throw new VoucherException('store', __('sale_returns.errors.store_required'));
            }

            $total += (int) data_get($line, 'amount_paisa');
        }

        $accounts = Account::withoutGlobalScope('business')->where('business_id', $voucher->business_id)
            ->where('status', Account::ACTIVE)->where('is_payment_account', true)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $refund = 0;

        // M13.18 (batch 9, added by hand): VAT given back, never more than the sale line had.
        $vat = VatLines::check(Business::findOrFail($voucher->business_id), $lines, 'output', recompute: false);
        foreach ($items as $line) {
            $saleVat = VatLines::vatOf($saleLines->get((string) data_get($line, 'ref_line_id')));
            if (VatLines::vatOf($line) > $saleVat) {
                throw new VoucherException('server_computed', __('sales.errors.server_computed'));
            }
        }
        $total += $vat['exclusive'];

        foreach ($lines as $line) {
            $kind = data_get($line, 'line_kind');
            if ($kind === 'item' || VatLines::isCarrier($line, 'output')) {
                continue;
            }
            if ($kind !== 'payment' || ! in_array((string) data_get($line, 'account_id'), $accounts, true) || (int) data_get($line, 'amount_paisa') <= 0) {
                throw new VoucherException('payment_account', __('sales.errors.payment_account'));
            }
            $refund += (int) data_get($line, 'amount_paisa');
        }

        if ($refund > $total) {
            throw new VoucherException('refund_over_total', __('sale_returns.errors.refund_over_total', ['refund' => Money::show($refund), 'total' => Money::show($total)]));
        }
        if (! $sale->party_id && $refund !== $total) {
            throw new VoucherException('cash_sale_full_refund', __('sale_returns.errors.cash_sale_full_refund'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $business = Business::findOrFail($voucher->business_id);
        $party = $voucher->party_id ? (string) $voucher->party_id : null;
        $saleLines = $this->saleLines($voucher);
        $costs = $this->unitCosts($voucher);
        $items = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('id', $lines->map(fn ($l) => data_get($l, 'item_id'))->filter()->all())->get()->keyBy('id');
        $out = new LedgerLines;
        $total = 0;
        $refund = 0;
        $vatTotal = 0; // M13.18 (batch 9)
        $lines = $lines->values();

        // Vouchers::create moves stock first: use the value each movement took in.
        $moved = $voucher->relationLoaded('movements')
            ? SaleCosts::match(SaleCosts::stocked($lines), $voucher->movements->where('movement_type', 'sale_return_in')->values())
            : [];

        foreach ($lines as $i => $line) {
            $amount = (int) data_get($line, 'amount_paisa');

            if (data_get($line, 'line_kind') === 'payment') {
                $out->credit((string) data_get($line, 'account_id'), $amount);
                $refund += $amount;

                continue;
            }

            if (VatLines::isCarrier($line)) {
                continue; // M13.18 the VAT line (batch 9): posted below as Dr 2050
            }

            $ref = (string) data_get($line, 'ref_line_id');
            $saleLine = $saleLines->get($ref);
            $op = $saleLine?->operation_id ? (string) $saleLine->operation_id : null;
            $asset = $saleLine?->asset_id ? (string) $saleLine->asset_id : null;
            $total += $amount;
            // M13.18 (batch 9, added by hand): VAT inside a VAT-inclusive price goes back to 2050, not 4900.
            $vatTotal += VatLines::vatOf($line);

            $out->debit(SalesSettings::account('sales_returns'), $amount - VatLines::inclusiveVat($line), $party, $op, $asset);

            if (data_get($line, 'stock_location_id') && (isset($moved[$i]) || isset($costs[$ref]))) {
                $cost = isset($moved[$i])
                    ? abs((int) $moved[$i]->total_cost_paisa)
                    : Num::amount(abs(Num::parse((string) data_get($line, 'qty_base'), Num::QTY)), $costs[$ref]);
                $item = $items->get(data_get($line, 'item_id'));
                if ($item && $cost > 0) {
                    $out->debit(StockAccounts::stockAccount($business, $item), $cost, null, $op, $asset);
                    $out->credit(SalesSettings::account('cogs'), $cost, null, $op, $asset);
                }
            }
        }

        // M13.18 (batch 9, added by hand): Dr 2050 for the VAT given back; the buyer's credit includes
        // VAT-exclusive VAT. Both 0 on a return without VAT.
        $out->debit(VatSettings::account('output'), $vatTotal);
        $out->credit(SalesSettings::account('receivable'), $total + VatLines::sums($lines)['carrier'] - $refund, $party);

        return $out->all();
    }

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        $costs = $this->unitCosts($voucher);
        $rows = [];

        foreach ($lines as $line) {
            if (data_get($line, 'line_kind') !== 'item' || ! data_get($line, 'stock_location_id')) {
                continue;
            }

            $rows[] = [
                'item' => (string) data_get($line, 'item_id'),
                'store' => (string) data_get($line, 'stock_location_id'),
                'type' => 'sale_return_in',
                'qty_base' => abs(Num::parse((string) data_get($line, 'qty_base'), Num::QTY)),
                'qty' => (string) data_get($line, 'qty'),
                'unit_id' => data_get($line, 'unit_id'),
                'factor' => Num::parse((string) data_get($line, 'factor'), Num::FACTOR),
                // FR-M12.03-05: at the cost the goods left with.
                'unit_cost' => $costs[(string) data_get($line, 'ref_line_id')] ?? 0,
            ] + (class_exists($lots = \App\Modules\Lots\Support\VoucherLots::class) ? $lots::saleReturn($voucher, $line) : []); // M09.03 back into the sale's lot (batch 7, added by hand)
        }

        return $rows;
    }

    private function saleLines(Voucher $voucher): Collection
    {
        $sale = Voucher::withoutGlobalScope('business')->find($voucher->ref_voucher_id);

        return $sale ? SalesBook::lines($sale, 'item')->keyBy(fn ($l) => (string) $l->id) : collect();
    }

    /** @return array<string, int> sale line id => unit cost (ten-thousandths) */
    private function unitCosts(Voucher $voucher): array
    {
        $saleId = (string) $voucher->ref_voucher_id;

        if (! isset(self::$unitCosts[$saleId])) {
            $sale = Voucher::withoutGlobalScope('business')->find($saleId);
            self::$unitCosts[$saleId] = $sale ? SaleCosts::saleLineUnitCosts($sale) : [];
        }

        return self::$unitCosts[$saleId];
    }
}
