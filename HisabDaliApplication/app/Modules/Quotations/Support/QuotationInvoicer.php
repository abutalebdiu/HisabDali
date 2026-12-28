<?php

namespace App\Modules\Quotations\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Models\QuotationLink;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M12.07 From order to money: "make invoice" and the advance.
 *
 *  - invoice(): the order (a quotation is made an order first) becomes a
 *    sale through SalesService::createSale (contract 5), with the quantity
 *    the user keeps of what is left on each line and the store picked now.
 *    A part takes its share of the line's discount (own + bill share, in
 *    proportion to the quantity; the last part takes what is left), sent as
 *    a taka line discount, so the sale's figures add up to the quotation's.
 *    VAT is worked out inside the sale builders (M13.18), not here. Each
 *    sale is linked (quotation_links) with what it took per line; a reversed
 *    sale gives it back (Quotations::refreshProgress).
 *  - advance(): money taken on an order is an ordinary collection voucher
 *    (SalesService::createCollection: money in, the party's credit), not set
 *    against older sales, with sales_order_id in its meta; when an invoice of
 *    the order is posted, the advance is set against it (applyAdvances), so
 *    the sale shows as paid by that collection.
 *
 * Added by hand.
 */
final class QuotationInvoicer
{
    /**
     * @param  array<string, mixed>  $input  voucher_date, lines (quotation line id => [qty, stock_location_id]), payments, notes, override_reason
     *
     * @throws QuotationException|SalesException
     */
    public static function invoice(Business $business, Quotation $quotation, array $input, ?string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $quotation, $input, $userId) {
            $q = Quotation::withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->findOrFail($quotation->getKey());
            $date = (string) $input['voucher_date'];
            // An order whose invoice was reversed before batch 28 may still say that all of it is billed.
            Quotations::refreshProgress($q);

            if (! $q->canInvoice()) {
                throw new QuotationException('cannot_invoice', ['status' => __('quotations.options.status.'.$q->status)], 'lines');
            }
            if ($date < $q->quote_date->format('Y-m-d')) {
                throw new QuotationException('invoice_before_quote', ['date' => $q->quote_date->format('d-m-Y')], 'voucher_date');
            }
            if (! $q->isOrder()) {
                $q = Quotations::order($business, $q, $userId, $date);
            }

            Quotations::refreshProgress($q);
            $taken = Quotations::invoicedByLine($q);
            $typed = (array) ($input['lines'] ?? []);
            $items = [];
            $linkLines = [];
            $fieldOf = [];

            foreach (QuotationLine::withoutGlobalScope('business')->where('quotation_id', $q->getKey())->orderBy('line_no')->get() as $line) {
                $id = (string) $line->id;
                $row = (array) ($typed[$id] ?? []);
                $want = filled($row['qty'] ?? null) ? Num::parse((string) $row['qty'], Num::QTY) : 0;

                if ($want <= 0) {
                    continue;
                }

                $lineQty = $line->qtyMilli();
                $left = max(0, $lineQty - ($taken[$id]['qty'] ?? 0));

                if ($want > $left) {
                    throw new QuotationException('over_left', [
                        'item' => $line->description,
                        'left' => \App\Support\Display::quantity(Num::format($left, 3)),
                    ], "lines.$id.qty");
                }

                $amount = Num::mulDiv($want, (int) $line->rate_paisa, 1000);
                $all = $line->allDiscountPaisa();
                $discount = $want === $left
                    ? max(0, $all - ($taken[$id]['discount'] ?? 0))
                    : Num::mulDiv($all, $want, max(1, $lineQty));
                $discount = min($discount, $amount);

                $fieldOf[count($items)] = $id;
                $items[] = [
                    'item_id' => (string) $line->item_id,
                    'stock_location_id' => filled($row['stock_location_id'] ?? null) ? (string) $row['stock_location_id'] : null,
                    'qty' => Num::format($want, 3),
                    'unit_id' => (string) $line->unit_id,
                    'rate' => Money::toTaka((int) $line->rate_paisa),
                    'discount_type' => 'amount',
                    'discount_value' => $discount > 0 ? Money::toTaka($discount) : null,
                ];
                $linkLines[$id] = ['qty' => $want, 'discount' => $discount];
            }

            if ($items === []) {
                throw new QuotationException('nothing_entered', [], 'lines');
            }

            try {
                [$sale] = SalesService::createSale($business, [
                    'voucher_date' => $date,
                    'party_id' => (string) $q->party_id,
                    'items' => $items,
                    'bill_discount_type' => 'amount',
                    'bill_discount_value' => null,
                    'payments' => (array) ($input['payments'] ?? []),
                    'charges' => [],
                    'notes' => filled($input['notes'] ?? null) ? (string) $input['notes'] : __('quotations.invoice.sale_note', ['order' => $q->order_number, 'number' => $q->number], 'bn'),
                    'override_reason' => $input['override_reason'] ?? null,
                    'discount_by' => $input['discount_by'] ?? null, // batch 39 (M66.03): who agreed to the discount of a school's order; the common form never sends it
                    // Batch 39 (M64.05): the bill goes to the site of a quotation for a big order.
                    'extra_meta' => \App\Modules\BuildQuotes\Support\QuoteSite::meta($q, $input['site_over'] ?? null),
                ], $userId);
            } catch (SalesException $e) {
                // Show the sale's refusal under the order line it belongs to.
                $field = $e->field;
                if (preg_match('/^items\.(\d+)\.(.+)$/', $field, $m) && isset($fieldOf[(int) $m[1]])) {
                    $field = 'lines.'.$fieldOf[(int) $m[1]].'.'.$m[2];
                }
                throw new QuotationException('sale_refused', ['message' => $e->userMessage()], $field);
            }

            $link = new QuotationLink;
            $link->forceFill([
                'business_id' => $business->getKey(),
                'quotation_id' => $q->getKey(),
                'kind' => QuotationLink::INVOICE,
                'voucher_id' => $sale->getKey(),
                'amount_paisa' => (int) $sale->total_paisa,
                'lines' => $linkLines,
                'created_by' => $userId,
            ])->save();

            self::applyAdvances($q);
            Quotations::refreshProgress($q);

            Audit::record('core.sales.quotation.invoiced', $q,
                summary: __('quotations.audit.invoiced', ['order' => $q->displayNumber(), 'sale' => $sale->number], 'bn'),
                meta: ['sale_id' => (string) $sale->getKey(), 'sale_number' => $sale->number, 'total_paisa' => (int) $sale->total_paisa, 'lines' => count($items)],
                business: $business);

            $quotation->setRawAttributes($q->getAttributes(), true);

            return $sale;
        });
    }

    /**
     * Money taken on an order before the invoice (a collection voucher).
     *
     * @param  array<string, mixed>  $input  voucher_date, payments, notes
     *
     * @throws QuotationException|SalesException
     */
    public static function advance(Business $business, Quotation $quotation, array $input, ?string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $quotation, $input, $userId) {
            $q = Quotation::withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->findOrFail($quotation->getKey());

            if (! $q->canTakeAdvance() || ! $q->party_id) {
                throw new QuotationException('cannot_advance', ['status' => __('quotations.options.status.'.$q->status)], 'payments');
            }

            $voucher = SalesService::createCollection($business, [
                'party_id' => (string) $q->party_id,
                'voucher_date' => (string) $input['voucher_date'],
                'payments' => (array) ($input['payments'] ?? []),
                'notes' => filled($input['notes'] ?? null) ? (string) $input['notes'] : __('quotations.advance.note', ['order' => $q->order_number], 'bn'),
                // SalesService (hand edit, batch 9): keep it off older sales and carry the order.
                'allocate' => false,
                'meta' => ['sales_order_id' => (string) $q->getKey(), 'sales_order_number' => (string) $q->order_number],
            ], $userId);

            $link = new QuotationLink;
            $link->forceFill([
                'business_id' => $business->getKey(),
                'quotation_id' => $q->getKey(),
                'kind' => QuotationLink::ADVANCE,
                'voucher_id' => $voucher->getKey(),
                'amount_paisa' => (int) $voucher->total_paisa,
                'lines' => [],
                'created_by' => $userId,
            ])->save();

            self::applyAdvances($q);

            Audit::record('core.sales.quotation.advance', $q,
                summary: __('quotations.audit.advance', ['order' => $q->displayNumber(), 'number' => $voucher->number, 'amount' => Money::toTaka((int) $voucher->total_paisa)], 'bn'),
                meta: ['voucher_id' => (string) $voucher->getKey(), 'amount_paisa' => (int) $voucher->total_paisa],
                business: $business);

            return $voucher;
        });
    }

    /**
     * Set the order's posted advances against its posted invoices that still
     * have money open, oldest first, by adding to each collection's
     * meta.allocations (the ledger is not touched: the collection already
     * credited the party). Returns the paisa set now.
     */
    public static function applyAdvances(Quotation $quotation): int
    {
        $links = QuotationLink::withoutGlobalScope('business')->where('quotation_id', $quotation->getKey())->orderBy('created_at')->get();
        $saleIds = $links->where('kind', QuotationLink::INVOICE)->pluck('voucher_id')->map(fn ($id) => (string) $id)->all();
        $advanceIds = $links->where('kind', QuotationLink::ADVANCE)->pluck('voucher_id')->map(fn ($id) => (string) $id)->all();

        if ($saleIds === [] || $advanceIds === []) {
            return 0;
        }

        $sales = Voucher::withoutGlobalScope('business')->whereIn('id', $saleIds)->where('status', Voucher::POSTED)
            ->orderBy('voucher_date')->orderBy('created_at')->get();
        $set = 0;

        foreach ($advanceIds as $advanceId) {
            $collection = Voucher::withoutGlobalScope('business')->where('status', Voucher::POSTED)->lockForUpdate()->find($advanceId);
            if (! $collection) {
                continue;
            }

            $meta = (array) $collection->meta;
            $allocations = array_values((array) ($meta['allocations'] ?? []));
            // What was set against an invoice that is reversed since is free again (batch 27).
            $gone = $allocations === [] ? [] : Voucher::withoutGlobalScope('business')->whereIn('id', array_column($allocations, 'voucher_id'))->where('status', '<>', Voucher::POSTED)->pluck('id')->map(fn ($id) => (string) $id)->all();
            $allocations = array_values(array_filter($allocations, fn ($a) => ! in_array((string) ($a['voucher_id'] ?? ''), $gone, true)));
            $free = (int) $collection->total_paisa - array_sum(array_map(fn ($a) => (int) ($a['amount_paisa'] ?? 0), $allocations));

            foreach ($sales as $sale) {
                if ($free <= 0) {
                    break;
                }

                $open = SalesBook::openOn($sale);
                $take = min($free, $open);

                if ($take <= 0) {
                    continue;
                }

                $allocations[] = ['voucher_id' => (string) $sale->id, 'number' => (string) $sale->number, 'amount_paisa' => $take, 'from_order_advance' => true];
                $free -= $take;
                $set += $take;

                // Saved after each sale so openOn() of the next one sees it.
                $meta['allocations'] = $allocations;
                $collection->forceFill(['meta' => $meta])->save();
            }
        }

        return $set;
    }
}
