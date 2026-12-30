<?php

namespace App\Modules\Sales\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Parties\Models\Party;

/**
 * M12.04 What a printed memo shows: the business, the buyer, the goods
 * (name, quantity, unit, rate, discount, amount), totals, what was paid
 * and how, and (when the owner keeps it on) the buyer's total due now.
 * No cost, no profit and no charges (FR-M12.04-03). Works for a sale, a
 * sale return and a collection receipt. Batch 9 (M13.18, added by hand):
 * vat_total_paisa (Σ VAT, 0 without VAT), vat_inclusive and
 * goods_subtotal_paisa (subtotal without the VAT line).
 */
final class MemoData
{
    public const TYPES = ['sale', 'sale_return', 'collection'];

    public static function for(Voucher $voucher): array
    {
        $business = Business::query()->findOrFail($voucher->business_id);
        $lines = VoucherLine::withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())
            ->with(['unit', 'account' => fn ($q) => $q->withoutGlobalScope('business')])->orderBy('line_no')->get();
        $party = $voucher->party_id ? Party::withoutGlobalScope('business')->find($voucher->party_id) : null;

        $serials = \App\Modules\Serials\Support\LineNumbers::of($voucher); // batch 38 (M63.01): IMEI and serial numbers under the line

        $rest = \App\Modules\RestBills\Support\BillLook::of($voucher); // batch 46 (M82.05): food, service charge and VAT of a restaurant's bill on lines of their own

        $lots = \App\Modules\MedGoods\Support\ReceiptLots::of($business, $voucher); // batch 46 (M83.03): batch and expiry of medicine, when the shop wants them

        $items = $lines->where('line_kind', VoucherLine::ITEM)->reject(fn (VoucherLine $l) => $rest !== null && (string) $l->item_id === $rest['charge_item'])->values()->map(fn (VoucherLine $l) => [
            'name' => (string) $l->description,
            'qty' => (string) $l->qty,
            'unit' => (string) ($l->unit?->symbol_bn ?: $l->unit?->name_bn ?: ''),
            'kg_per_maund' => ((array) $l->meta)['kg_per_maund'] ?? null,
            'rate' => (int) $l->rate_paisa,
            'amount' => (int) $l->amount_paisa,
            'discount' => (int) $l->discount_paisa,
            'serials' => $serials[(string) $l->id] ?? [],
            'lots' => $lots[(string) $l->item_id] ?? [],
        ]);

        $payments = $lines->where('line_kind', VoucherLine::PAYMENT)->values()->map(fn (VoucherLine $l) => [
            'account' => (string) ($l->account?->name_bn ?? ''),
            'amount' => (int) $l->amount_paisa,
        ]);

        $owner = $business->owner_id ? \App\Models\User::query()->find($business->owner_id) : null;
        // M13.18 VAT (batch 9, added by hand): Σ VAT of the lines (0 without VAT). With VAT-exclusive
        // prices the voucher's subtotal_paisa includes the VAT line, so goods_subtotal_paisa is the
        // goods' value to show as the subtotal when vat_total_paisa > 0.
        $vat = \App\Modules\Vat\Support\VatLines::summary($voucher, $lines);

        return [
            'business' => $business,
            'voucher' => $voucher,
            'party' => $party,
            'items' => $items,
            'rest' => $rest,
            'payments' => $payments,
            'phone' => SalesSettings::memo($business, 'phone') ?: ($owner?->mobile ?? null),
            'footer' => (string) SalesSettings::memo($business, 'footer'),
            'totalDue' => $party && (bool) SalesSettings::memo($business, 'show_total_due')
                ? max(0, SalesBook::receivable((string) $business->getKey(), (string) $party->id))
                : null,
            'perPage' => (int) SalesSettings::get('memo.max_lines_per_page'),
            'vat_total_paisa' => $vat['vat'],
            'vat_inclusive' => $vat['inclusive'],
            'goods_subtotal_paisa' => $vat['goods_subtotal'],
        ];
    }
}
