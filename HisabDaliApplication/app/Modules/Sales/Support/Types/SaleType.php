<?php

namespace App\Modules\Sales\Support\Types;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\LedgerLines;
use App\Modules\Sales\Support\SaleCosts;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * M12.01 Sale (type "sale", number SL-YY-SRV0-NNNN), posted by rule
 * sale.v1 (BR-M12.01-01):
 *
 *   Dr each money account          its payment line
 *   Dr 1100 পাওনা (buyer)            due = total − paid
 *   Cr 4010 / 4020 (by item kind)  each line's amount − its discount (net:
 *                                  the owner's rule, no discount expense)
 *   Dr 5010 / Cr stock account     the cost of each line's sale_out movement
 *   Dr charge heading / Cr money   selling costs, outside the bill
 *
 * Income and cost lines carry the line's crop cycle and plot when it has
 * one (FR-M12.01-08; SaleCycles stand-in). Stock leaves through
 * StockService with type sale_out at the moving average (FR-M12.01-05).
 *
 * check() repeats every rule the form applies, so a sale that reaches the
 * engine another way (sync, AI draft, seeder) is held to the same rules:
 * amounts are recomputed (rule server_computed), money lines are money
 * accounts, paid ≤ total, a due needs a buyer, and the discount is within
 * the person's limit (M12.05).
 */
class SaleType extends BaseVoucherType
{
    public function key(): string
    {
        return 'sale';
    }

    /** Audit events core.sales.sale.created / .reversed. */
    public function auditPrefix(): string
    {
        return 'core.sales.sale';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $lines = $lines->values();
        $business = Business::findOrFail($voucher->business_id);
        $items = $lines->filter(fn ($l) => data_get($l, 'line_kind') === 'item')->values();
        $max = (int) SalesSettings::get('max_item_lines');

        if ($items->isEmpty()) {
            throw new VoucherException('required', __('sales.errors.no_lines'));
        }
        if ($items->count() > $max) {
            throw new VoucherException('max', __('sales.errors.too_many_lines', ['max' => $max]));
        }

        foreach ($lines as $line) {
            $kind = data_get($line, 'line_kind');
            if (! in_array($kind, ['item', 'payment', 'charge'], true)) {
                // Set-off on 2110 (দাদন) waits for M13.05 Loans; account lines are not part of a sale.
                throw new VoucherException('line_kind', __('sales.errors.line_kind'));
            }
        }

        $itemModels = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('id', $items->map(fn ($l) => data_get($l, 'item_id'))->all())->get()->keyBy('id');

        $subtotal = 0;
        $discount = 0;
        $own = [];

        foreach ($items as $line) {
            $item = $itemModels->get(data_get($line, 'item_id'));

            if (! $item) {
                throw new VoucherException('not_found', __('sales.errors.item_missing', ['n' => data_get($line, 'line_no')]));
            }

            $qty = Num::parse((string) data_get($line, 'qty'), Num::QTY);
            $factor = Num::parse((string) data_get($line, 'factor'), Num::FACTOR);
            $rate = (int) data_get($line, 'rate_paisa');
            $amount = (int) data_get($line, 'amount_paisa');
            $lineDiscount = (int) data_get($line, 'discount_paisa', 0);

            if ($qty <= 0 || $factor <= 0 || $rate < 0) {
                throw new VoucherException('required', __('sales.errors.qty_required', ['n' => data_get($line, 'line_no')]));
            }

            // FR-M12.01-02: the server's figures, never the client's.
            if (Num::toBase($qty, $factor) !== Num::parse((string) data_get($line, 'qty_base'), Num::QTY)
                || Num::mulDiv($qty, $rate, 1000) !== $amount) {
                throw new VoucherException('server_computed', __('sales.errors.server_computed'));
            }

            if ($lineDiscount < 0 || $lineDiscount > $amount) {
                throw new VoucherException('line_discount_over', __('sales.errors.line_discount_over', ['item' => $item->name]));
            }

            $stocked = $item->item_type !== 'service' && $item->track_stock;
            if ($stocked !== (bool) data_get($line, 'stock_location_id')) {
                throw new VoucherException('store', __('sales.errors.store_required', ['item' => $item->name]));
            }

            $subtotal += $amount;
            $discount += $lineDiscount;
            $own[] = ['amount' => $amount, 'discount' => (int) (((array) data_get($line, 'meta', []))['line_discount_paisa'] ?? 0), 'name' => (string) $item->name];
        }

        if ((int) $voucher->discount_paisa !== $discount) {
            throw new VoucherException('server_computed', __('sales.errors.server_computed'));
        }

        $total = $subtotal - $discount;
        $paid = 0;
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Account::ACTIVE)->get()->keyBy('id');

        foreach ($lines as $line) {
            $kind = data_get($line, 'line_kind');
            $account = $accounts->get(data_get($line, 'account_id'));
            $amount = (int) data_get($line, 'amount_paisa');

            if ($kind === 'payment') {
                if (! $account || ! $account->is_payment_account || $amount <= 0) {
                    throw new VoucherException('payment_account', __('sales.errors.payment_account'));
                }
                $paid += $amount;
            }

            if ($kind === 'charge') {
                $from = $accounts->get(data_get($line, 'paid_from_account_id'));
                if (! $account || ! $account->is_category || $account->account_type !== 'expense' || ! $from || ! $from->is_payment_account || $amount <= 0) {
                    throw new VoucherException('charge_account', __('sales.errors.charge_account'));
                }
            }
        }

        if ($paid > $total) {
            throw new VoucherException('paid_over_total', __('sales.errors.paid_over_total', ['paid' => Money::show($paid), 'total' => Money::show($total)]));
        }

        if ($total - $paid > 0 && ! $voucher->party_id) {
            throw new VoucherException('buyer_needed', __('sales.errors.buyer_needed'));
        }

        try {
            DiscountLimits::check($business, $voucher->created_by ?: Auth::id(), $subtotal, $discount, $own);
        } catch (SalesException $e) {
            throw new VoucherException($e->reason, $e->userMessage(), ['field' => $e->field]);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $lines = $lines->values();
        $business = Business::findOrFail($voucher->business_id);
        $party = $voucher->party_id ? (string) $voucher->party_id : null;
        $items = Item::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('id', $lines->map(fn ($l) => data_get($l, 'item_id'))->filter()->all())->get()->keyBy('id');
        $costs = SaleCosts::forSale($voucher, $lines);
        $out = new LedgerLines;
        $paid = 0;
        $total = 0;
        $cycles = [];

        foreach ($lines as $i => $line) {
            $kind = data_get($line, 'line_kind');
            $amount = (int) data_get($line, 'amount_paisa');

            if ($kind === 'payment') {
                $out->debit((string) data_get($line, 'account_id'), $amount);
                $paid += $amount;

                continue;
            }

            if ($kind !== 'item') {
                continue;
            }

            /** @var Item $item */
            $item = $items->get(data_get($line, 'item_id'));
            $op = data_get($line, 'operation_id') ?: null;
            $asset = data_get($line, 'asset_id') ?: null;
            $net = $amount - (int) data_get($line, 'discount_paisa', 0);
            $total += $net;
            $cycles[] = $op.'|'.$asset;

            $out->credit(LedgerLines::incomeAccount($business, $item), $net, $party, $op, $asset);

            if (isset($costs[$i]) && $costs[$i] > 0) {
                $out->debit(SalesSettings::account('cogs'), $costs[$i], null, $op, $asset);
                $out->credit(StockAccounts::stockAccount($business, $item), $costs[$i], null, $op, $asset);
            }
        }

        $out->debit(SalesSettings::account('receivable'), $total - $paid, $party);

        // A charge carries the cycle only when every item line shares one (FR-M12.01-11).
        $shared = count(array_unique($cycles)) === 1 ? explode('|', $cycles[0]) : [null, null];
        foreach ($lines as $line) {
            if (data_get($line, 'line_kind') === 'charge') {
                $amount = (int) data_get($line, 'amount_paisa');
                $out->debit((string) data_get($line, 'account_id'), $amount, null, $shared[0] ?: null, $shared[1] ?: null);
                $out->credit((string) data_get($line, 'paid_from_account_id'), $amount);
            }
        }

        return $out->all();
    }

    public function stockMoves(Voucher $voucher, Collection $lines): array
    {
        $rows = [];

        foreach ($lines->values() as $line) {
            if (data_get($line, 'line_kind') !== 'item' || ! data_get($line, 'stock_location_id')) {
                continue;
            }

            $rows[] = [
                'item' => (string) data_get($line, 'item_id'),
                'store' => (string) data_get($line, 'stock_location_id'),
                'type' => 'sale_out',
                'qty_base' => abs(Num::parse((string) data_get($line, 'qty_base'), Num::QTY)),
                'qty' => (string) data_get($line, 'qty'),
                'unit_id' => data_get($line, 'unit_id'),
                'factor' => Num::parse((string) data_get($line, 'factor'), Num::FACTOR),
            ] + (class_exists($lots = \App\Modules\Lots\Support\VoucherLots::class) ? $lots::out($line) : []); // M09.03 lot (batch 7, added by hand)
        }

        return $rows;
    }
}
