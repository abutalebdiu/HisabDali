<?php

namespace App\Modules\Purchases\Support\Types;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Purchases\Support\PurchaseMath;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Purchases\Support\PurchaseText;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vat\Support\VatLines;
use App\Modules\Vat\Support\VatSettings;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * M11.01 / M11.04 Purchase (prefix PU), posting rule purchase.v1
 * (BR-M11.01-01):
 *
 *   stocked item line   Dr stock account by item kind (1200/1210/1220), net + added charge share
 *   non-stock item line Dr expense (5290 stand-in), net, with operation and asset
 *   fixed-asset line    Dr its fixed_asset account (1400 …), net, with asset
 *   payment line        Cr its money account
 *   due (total − paid)  Cr 2010 Payable with the supplier
 *   charge, add to cost Cr paid_from (the debit sits inside the stock lines)
 *   charge, not added   Dr its expense account / Cr paid_from
 *   input VAT           Dr 1150 (M13.18, batch 9): the VAT line, or the VAT inside VAT-inclusive prices
 *
 * Stock: one purchase_in movement per stocked line at its stock cost
 * (FR-M11.04-01, -02); the shortage revaluation of BR-M13.07-09 is posted
 * by StockService itself.
 */
class PurchaseType extends BaseVoucherType
{
    public function key(): string
    {
        return 'purchase';
    }

    public function auditPrefix(): string
    {
        return 'core.purchase.purchase';
    }

    public function memo(Voucher $voucher): ?string
    {
        $party = $voucher->party_id ? $voucher->party()->value('name') : null;

        return mb_substr(trim(__('purchases.memo.voucher', ['number' => (string) $voucher->number, 'party' => $party ?? __('purchases.cash_purchase', [], 'bn')], 'bn')), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [
            VoucherLine::ITEM => [0, PHP_INT_MAX],
            VoucherLine::ACCOUNT => [0, PHP_INT_MAX],
            VoucherLine::PAYMENT => [0, PHP_INT_MAX],
            VoucherLine::CHARGE => [0, PHP_INT_MAX],
        ]);

        $goods = $lines->whereIn('line_kind', [VoucherLine::ITEM, VoucherLine::ACCOUNT]);

        if ($goods->isEmpty()) {
            throw new VoucherException('no_lines', __('purchases.messages.no_lines'));
        }

        if ($lines->count() > (int) PurchaseSettings::get('max_lines')) {
            throw new VoucherException('too_many_lines', __('purchases.messages.max_lines', ['max' => PurchaseSettings::get('max_lines')]));
        }

        $items = $this->items($voucher, $lines);
        $hasStocked = false;

        foreach ($this->ofKind($lines, VoucherLine::ITEM) as $line) {
            $item = $items[$line->item_id] ?? null;

            if (! $item) {
                throw new VoucherException('item_not_found', __('purchases.messages.item_missing'), ['field' => 'lines']);
            }

            if (Num::parse((string) $line->qty_base, Num::QTY) <= 0 || (int) $line->amount_paisa < 0) {
                throw new VoucherException('bad_line', __('purchases.messages.bad_line', ['item' => $item->name]));
            }

            if ($this->stocked($item)) {
                $hasStocked = true;

                if (! $line->stock_location_id) {
                    throw new VoucherException('store_required', __('purchases.messages.store_required', ['item' => $item->name]));
                }
            }
        }

        // M13.18 VAT (batch 9, added by hand): VAT on each line is the server's figure and the VAT line
        // is Σ VAT-exclusive VAT on 1150; that line is not a fixed asset.
        VatLines::check(Business::query()->findOrFail($voucher->business_id), $lines, 'input');

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            if (VatLines::isCarrier($line, 'input')) {
                continue;
            }

            $account = $this->account($voucher, $line->account_id);

            if ($account->subtype !== PurchaseSettings::get('fixed_asset_subtype') || (int) $line->amount_paisa <= 0) {
                throw new VoucherException('fixed_asset_only', __('purchases.messages.fixed_asset_only'));
            }
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }

        $this->requirePositive($this->ofKind($lines, VoucherLine::PAYMENT));

        foreach ($this->ofKind($lines, VoucherLine::CHARGE) as $line) {
            if ((int) $line->amount_paisa <= 0) {
                throw new VoucherException('amount_required', __('purchases.messages.charge_amount'));
            }

            $this->paymentAccount($voucher, $line->paid_from_account_id);

            if ($line->add_to_cost) {
                if (! $hasStocked) {
                    throw new VoucherException('charge_needs_stock', __('purchases.messages.charge_needs_stock'));
                }
            } else {
                $account = $this->account($voucher, $line->account_id);

                if ($account->account_type !== 'expense') {
                    throw new VoucherException('charge_account', __('purchases.messages.charge_account'));
                }
            }
        }

        $total = (int) $voucher->total_paisa;
        $paid = (int) $voucher->paid_paisa;

        if ($paid > $total) {
            throw new VoucherException('paid_above_total', __('purchases.messages.paid_more_than_total', [
                'paid' => PurchaseText::money($paid), 'total' => PurchaseText::money($total),
            ]), ['field' => 'payments']);
        }

        if ($total - $paid > 0 && ! $voucher->party_id) {
            throw new VoucherException('supplier_needed', __('purchases.messages.supplier_needed'), ['field' => 'party_id']);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $business = Business::query()->find($voucher->business_id);
        StockAccounts::ensureBooks($business);

        $items = $this->items($voucher, $lines);
        $keyed = $lines->keyBy('line_no');
        $costs = self::lessInclusiveVat(PurchaseMath::costs($keyed, $this->stockedMap($keyed, $items)), $keyed);
        $rows = [];
        $vatTotal = 0; // M13.18 (batch 9)

        foreach ($keyed as $id => $line) {
            $none = ['party_id' => null, 'operation_id' => null, 'asset_id' => null];

            switch ($line->line_kind) {
                case VoucherLine::ITEM:
                    $item = $items[$line->item_id];
                    $text = PurchaseText::lineMemo('purchases.memo.line', $item, $line);
                    $vatTotal += VatLines::inclusiveVat($line); // M13.18 VAT inside the price (batch 9)

                    if ($this->stocked($item)) {
                        $rows[] = ['account' => StockAccounts::stockAccount($business, $item), 'debit' => $costs[$id]['cost'], 'description' => $text] + $none;
                    } else {
                        $rows[] = ['account' => (string) PurchaseSettings::get('non_stock_expense_account'), 'debit' => $costs[$id]['net'], 'description' => $text,
                            'party_id' => null, 'operation_id' => $line->operation_id, 'asset_id' => $line->asset_id];
                    }
                    break;

                case VoucherLine::ACCOUNT:
                    // M13.18 (batch 9): the VAT line posts Dr 1150 with the line's amount, like any account line.
                    $rows[] = ['account' => $line->account_id, 'debit' => $costs[$id]['net'], 'description' => mb_substr((string) $line->description, 0, 200) ?: null,
                        'party_id' => null, 'operation_id' => null, 'asset_id' => $line->asset_id];
                    break;

                case VoucherLine::PAYMENT:
                    $rows[] = ['account' => $line->account_id, 'credit' => (int) $line->amount_paisa] + $none;
                    break;

                case VoucherLine::CHARGE:
                    if (! $line->add_to_cost) {
                        $rows[] = ['account' => $line->account_id, 'debit' => (int) $line->amount_paisa, 'description' => mb_substr((string) $line->description, 0, 200)] + $none;
                    }
                    $rows[] = ['account' => $line->paid_from_account_id, 'credit' => (int) $line->amount_paisa, 'description' => mb_substr((string) $line->description, 0, 200)] + $none;
                    break;
            }
        }

        // M13.18 (batch 9, added by hand): VAT inside VAT-inclusive prices, taken out of stock / expense above.
        if ($vatTotal > 0) {
            $rows[] = ['account' => VatSettings::account('input'), 'debit' => $vatTotal, 'party_id' => null, 'operation_id' => null, 'asset_id' => null,
                'description' => mb_substr(__('vat.line.input', [], 'bn'), 0, 200)];
        }

        $due = (int) $voucher->total_paisa - (int) $voucher->paid_paisa;

        if ($due > 0) {
            $rows[] = ['account' => PurchaseSettings::account('payable'), 'credit' => $due, 'party_id' => $voucher->party_id, 'operation_id' => null, 'asset_id' => null,
                'description' => mb_substr(__('purchases.memo.due', ['number' => (string) $voucher->number], 'bn'), 0, 200)];
        }

        // A free sample with no charge posts nothing (FR-M11.01-10): no entry rather than an empty one.
        return array_values(array_filter($rows, fn (array $r) => (int) ($r['debit'] ?? 0) !== 0 || (int) ($r['credit'] ?? 0) !== 0));
    }

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        $items = $this->items($voucher, $lines);
        $keyed = $lines->keyBy('line_no');
        $costs = self::lessInclusiveVat(PurchaseMath::costs($keyed, $this->stockedMap($keyed, $items)), $keyed);
        $moves = [];

        foreach ($keyed as $id => $line) {
            if ($line->line_kind !== VoucherLine::ITEM || ! $this->stocked($items[$line->item_id])) {
                continue;
            }

            $moves[] = [
                'item' => $items[$line->item_id],
                'store' => $line->stock_location_id,
                'type' => 'purchase_in',
                'qty_base' => Num::parse((string) $line->qty_base, Num::QTY),
                'total_paisa' => $costs[$id]['cost'],
                'qty' => (string) $line->qty,
                'unit_id' => $line->unit_id,
                'factor' => Num::parse((string) ($line->factor ?? '1'), Num::FACTOR),
            ] + (class_exists($lots = \App\Modules\Lots\Support\VoucherLots::class) ? $lots::purchase($voucher, $line, $items[$line->item_id]) : []); // M11.04 lot (batch 7, added by hand)
        }

        return $moves;
    }

    // ------------------------------------------------------------------ helpers

    /**
     * M13.18 (batch 9, added by hand): with VAT-inclusive prices the input
     * VAT inside an item line is not stock or expense; take it off the
     * line's net and cost (it is posted to 1150). Lines without VAT are
     * returned as they are.
     *
     * @param  array<int|string, array{net: int, charge: int, cost: int}>  $costs
     * @return array<int|string, array{net: int, charge: int, cost: int}>
     */
    public static function lessInclusiveVat(array $costs, Collection $keyed): array
    {
        foreach ($costs as $key => $c) {
            $vat = isset($keyed[$key]) && $keyed[$key]->line_kind === VoucherLine::ITEM ? VatLines::inclusiveVat($keyed[$key]) : 0;

            if ($vat > 0) {
                $costs[$key] = ['net' => $c['net'] - $vat, 'charge' => $c['charge'], 'cost' => $c['cost'] - $vat];
            }
        }

        return $costs;
    }

    /** Does this item keep stock (M04.02 track_stock, not a service)? */
    protected function stocked(Item $item): bool
    {
        return (bool) $item->track_stock && $item->item_type !== 'service';
    }

    /** @return Collection<string, Item> */
    protected function items(Voucher $voucher, Collection $lines): Collection
    {
        $ids = $lines->pluck('item_id')->filter()->unique()->values()->all();

        return Item::withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereIn('id', $ids)->get()->keyBy('id');
    }

    /** line key => stocked item line? */
    protected function stockedMap(Collection $lines, Collection $items): array
    {
        return $lines->map(fn ($line) => $line->line_kind === VoucherLine::ITEM
            && isset($items[$line->item_id]) && $this->stocked($items[$line->item_id]))->all();
    }

    /** Fixed-asset accounts of the business (subtype fixed_asset), for the form. */
    public static function fixedAssetAccounts(string $businessId): array
    {
        return Account::withoutGlobalScope('business')->where('business_id', $businessId)->pickable()
            // 1490 (M33.05, batch 25) holds what assets have lost: nothing is bought on it.
            ->where('subtype', PurchaseSettings::get('fixed_asset_subtype'))->where('code', '!=', '1490')->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => $a->optionLabel()])->all();
    }
}
