<?php

namespace App\Modules\Quotations\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Models\QuotationLink;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M12.07 The one way quotations and orders change: save (with lines),
 * sent, accepted, rejected, expired, ordered (the customer becomes a
 * party if they were a prospect), cancelled; and the order's progress
 * (invoiced quantities from the posted sales made from it). The invoice
 * and the advance are in QuotationInvoicer. Every step is audited.
 * Added by hand.
 *
 *   draft → sent → accepted ─┐
 *     │       │      │       ├→ ordered → part_invoiced → invoiced
 *     └───────┴──────┴───────┘
 *   draft/sent → expired (valid_until passed; saving with a new date makes it a draft again)
 *   draft/sent/accepted → rejected;  anything not invoiced → cancelled
 */
final class Quotations
{
    /**
     * Make or change a quotation with its lines.
     *
     * @param  array<string, mixed>  $data  QuotationRequest::serviceData()
     *
     * @throws QuotationException
     */
    public static function save(Business $business, ?Quotation $quotation, array $data, ?string $userId): Quotation
    {
        return DB::transaction(function () use ($business, $quotation, $data, $userId) {
            $businessId = (string) $business->getKey();
            $built = QuotationBuilder::build($business, $data);

            if ($quotation !== null) {
                $quotation = Quotation::withoutGlobalScope('business')->where('business_id', $businessId)->lockForUpdate()->findOrFail($quotation->getKey());
                if (! $quotation->isEditable()) {
                    throw new QuotationException('not_editable', ['status' => __('quotations.options.status.'.$quotation->status)], 'items');
                }
            }

            $isNew = $quotation === null;
            $quotation ??= new Quotation;
            $before = $isNew ? [] : $quotation->only(['party_id', 'prospect_name', 'quote_date', 'valid_until', 'total_paisa', 'status']);

            $kind = in_array($data['doc_kind'] ?? null, Quotation::KINDS, true) ? $data['doc_kind'] : 'quotation';
            $partyId = filled($data['party_id'] ?? null) ? (string) $data['party_id'] : null;

            if ($partyId === null && blank($data['prospect_name'] ?? null)) {
                throw new QuotationException('customer_required', [], 'party_id');
            }

            $quotation->forceFill([
                'business_id' => $businessId,
                'doc_kind' => $kind,
                'party_id' => $partyId,
                'prospect_name' => $partyId ? null : trim((string) $data['prospect_name']),
                'prospect_mobile' => $partyId ? null : ($data['prospect_mobile'] ?? null),
                'quote_date' => (string) $data['quote_date'],
                'valid_until' => (string) $data['valid_until'],
                'notes' => $data['notes'] ?? null,
                'terms' => $data['terms'] ?? null,
                'bill_discount_type' => $built['bill']['type'],
                'bill_discount_value' => $built['bill']['value'],
                'subtotal_paisa' => $built['totals']['subtotal'],
                'discount_paisa' => $built['totals']['discount'],
                'total_paisa' => $built['totals']['total'],
                'vat_paisa' => $built['totals']['vat'],
                'updated_by' => $userId,
            ]);

            if ($isNew) {
                $quotation->forceFill([
                    'number' => DocSeries::next($businessId, 'quotations', 'number', QuotationSettings::prefix($kind), (string) $data['quote_date']),
                    'status' => Quotation::DRAFT,
                    'created_by' => $userId,
                ]);
            } elseif ($quotation->status === Quotation::EXPIRED && (string) $data['valid_until'] >= QuotationSettings::today()) {
                // A new valid-until date brings an expired quotation back as a draft.
                $quotation->forceFill(['status' => Quotation::DRAFT, 'expired_at' => null]);
            }

            $quotation->save();

            QuotationLine::withoutGlobalScope('business')->where('quotation_id', $quotation->getKey())->delete();
            foreach ($built['lines'] as $line) {
                $row = new QuotationLine;
                $row->forceFill([...$line, 'business_id' => $businessId, 'quotation_id' => $quotation->getKey(), 'invoiced_qty' => '0.000'])->save();
            }

            $after = $quotation->only(['party_id', 'prospect_name', 'quote_date', 'valid_until', 'total_paisa', 'status']);
            Audit::record(
                $isNew ? 'core.sales.quotation.created' : 'core.sales.quotation.updated',
                $quotation,
                summary: __($isNew ? 'quotations.audit.created' : 'quotations.audit.updated', ['number' => $quotation->number], 'bn'),
                changes: $isNew ? [] : self::diff($before, $after),
                meta: ['total_paisa' => $quotation->total_paisa, 'lines' => count($built['lines'])],
                business: $business,
            );

            return $quotation;
        });
    }

    /** Mark as sent (print, link or SMS). A draft becomes "sent"; other statuses stay. */
    public static function markSent(Quotation $quotation, string $how, ?string $userId, ?string $mobile = null): void
    {
        DB::transaction(function () use ($quotation, $how, $userId, $mobile) {
            $row = self::locked($quotation);
            if (! $row->isSendable()) {
                throw new QuotationException('not_sendable', [], 'send');
            }

            $old = $row->status;
            $row->forceFill([
                'status' => $row->status === Quotation::DRAFT ? Quotation::SENT : $row->status,
                'sent_at' => now(),
                'sent_by_sms_to' => $mobile ?? $row->sent_by_sms_to,
                'updated_by' => $userId,
            ])->save();

            Audit::record('core.sales.quotation.sent', $row,
                summary: __('quotations.audit.sent', ['number' => $row->number, 'how' => __('quotations.send.how.'.$how, [], 'bn')], 'bn'),
                changes: $old !== $row->status ? ['status' => [$old, $row->status]] : [],
                meta: ['how' => $how]);

            $quotation->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** The customer agreed. */
    public static function accept(Quotation $quotation, ?string $userId): void
    {
        self::move($quotation, fn (Quotation $q) => $q->canAccept(), Quotation::ACCEPTED, ['accepted_at' => now()], 'accepted', $userId);
    }

    /** The customer said no (with a reason). */
    public static function reject(Quotation $quotation, string $reason, ?string $userId): void
    {
        self::move($quotation, fn (Quotation $q) => $q->canReject(), Quotation::REJECTED, ['rejected_at' => now(), 'status_reason' => $reason], 'rejected', $userId, $reason);
    }

    /** Cancel (with a reason). An order with a posted invoice is refused (reverse the sale first). */
    public static function cancel(Quotation $quotation, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($quotation, $reason, $userId) {
            self::locked($quotation); // batch 39: a challan that is being written waits, or is seen below
            self::refreshProgress($quotation);
            \App\Modules\SchoolOrders\Support\SchoolOrders::holds($quotation) && throw new QuotationException('school_challan', ['number' => $quotation->displayNumber()], 'status'); // batch 39 (M66.03): goods of a school are out
            self::move($quotation, fn (Quotation $q) => $q->canCancel(), Quotation::CANCELLED, ['cancelled_at' => now(), 'status_reason' => $reason], 'cancelled', $userId, $reason);
        });
    }

    /**
     * Make the sales order: an OR- number, the order date, and the customer
     * as a party (a prospect becomes a party with the customer role, or the
     * party with the same mobile is used).
     *
     * @throws QuotationException
     */
    public static function order(Business $business, Quotation $quotation, ?string $userId, ?string $date = null): Quotation
    {
        return DB::transaction(function () use ($business, $quotation, $userId, $date) {
            $row = self::locked($quotation);

            if ($row->isOrder()) {
                return $row;
            }
            if (! $row->canOrder()) {
                throw new QuotationException('cannot_order', ['status' => __('quotations.options.status.'.$row->status)], 'order');
            }

            $date ??= QuotationSettings::today();
            $partyId = self::ensureParty($business, $row);
            $old = $row->status;

            $row->forceFill([
                'party_id' => $partyId,
                'status' => Quotation::ORDERED,
                'order_number' => DocSeries::next((string) $business->getKey(), 'quotations', 'order_number', QuotationSettings::prefix('order'), $date),
                'ordered_on' => $date,
                'accepted_at' => $row->accepted_at ?? now(),
                'updated_by' => $userId,
            ])->save();

            Audit::record('core.sales.quotation.ordered', $row,
                summary: __('quotations.audit.ordered', ['number' => $row->number, 'order' => $row->order_number], 'bn'),
                changes: ['status' => [$old, Quotation::ORDERED]],
                meta: ['order_number' => $row->order_number, 'party_id' => $partyId], business: $business);

            $quotation->setRawAttributes($row->getAttributes(), true);

            return $row;
        });
    }

    /**
     * More (or, below zero, less again) of some lines of an order at the price
     * and discount that were agreed: more goods went out than were ordered, with
     * a word why, or that delivery was taken back. Never below what is billed.
     * The caller asks for the word and keeps it. Batch 42 (M70.05).
     *
     * @param  array<string, int>  $more  order line id => thousandths
     *
     * @throws QuotationException cannot_invoice
     */
    public static function more(Business $business, Quotation $quotation, array $more, ?string $userId): void
    {
        DB::transaction(function () use ($business, $quotation, $more, $userId) {
            $row = self::locked($quotation);
            $row->isOrder() || throw new QuotationException('cannot_invoice', ['status' => __('quotations.options.status.'.$row->status)], 'lines');
            $taken = self::invoicedByLine($row);

            foreach (QuotationLine::withoutGlobalScope('business')->where('quotation_id', $row->getKey())->whereIn('id', array_keys($more))->get() as $line) {
                $qty = max($taken[(string) $line->id]['qty'] ?? 0, 1, $line->qtyMilli() + (int) $more[(string) $line->id]);
                $amount = Num::mulDiv($qty, (int) $line->rate_paisa, 1000);
                // A discount in taka stays the sum that was agreed.
                $own = $line->discount_type === 'percent' ? \App\Modules\Sales\Support\SaleBuilder::discount('percent', $line->discount_value, $amount) : (int) $line->discount_paisa;
                $vat = $line->vat_percent === null ? 0 : (int) Bridges::lineVat($business, (string) $line->item_id, $amount - $own - (int) $line->bill_share_paisa, $row->quote_date->format('Y-m-d'))['vat_paisa'];
                $line->forceFill(['qty' => Num::format($qty, 3), 'invoiced_qty' => Num::format(min($qty, $taken[(string) $line->id]['qty'] ?? 0), 3), 'amount_paisa' => $amount, 'discount_paisa' => $own, 'vat_paisa' => $vat])->save();
            }

            $lines = QuotationLine::withoutGlobalScope('business')->where('quotation_id', $row->getKey())->get();
            $was = (int) $row->total_paisa;
            $subtotal = (int) $lines->sum('amount_paisa');
            $discount = (int) $lines->sum(fn (QuotationLine $l) => $l->allDiscountPaisa());
            $row->forceFill(['subtotal_paisa' => $subtotal, 'discount_paisa' => $discount, 'total_paisa' => $subtotal - $discount, 'vat_paisa' => (int) $lines->sum('vat_paisa'), 'updated_by' => $userId])->save();
            Audit::record('core.sales.quotation.more', $row, summary: __('quotations.audit.more', ['number' => $row->displayNumber()], 'bn'), changes: ['total_paisa' => [$was, $subtotal - $discount]], business: $business);
            self::refreshProgress($row);
            $quotation->setRawAttributes($row->getAttributes(), true);
        });
    }

    /**
     * Expire the open quotations past their date: one business (on read), or
     * every business (the daily job, wiring B). Returns how many changed.
     */
    public static function expireDue(?Business $business = null): int
    {
        $today = QuotationSettings::today();
        $count = 0;

        Quotation::withoutGlobalScope('business')
            ->when($business, fn ($q) => $q->where('business_id', $business->getKey()))
            ->whereIn('status', Quotation::OPEN)
            ->whereDate('valid_until', '<', $today)
            ->chunkById(200, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    $old = $row->status;
                    $row->forceFill(['status' => Quotation::EXPIRED, 'expired_at' => now()])->save();
                    Audit::record('core.sales.quotation.expired', $row,
                        summary: __('quotations.audit.expired', ['number' => $row->number], 'bn'),
                        changes: ['status' => [$old, Quotation::EXPIRED]],
                        business: (string) $row->business_id, actorType: 'system');
                    $count++;
                }
            });

        return $count;
    }

    /** For the daily schedule (routes/console.php, wiring B). */
    public static function runDaily(): int
    {
        return self::expireDue();
    }

    /**
     * What posted sales made from the order took per line (quantity in
     * thousandths, discount in paisa), from the links whose sale is still posted.
     *
     * @return array<string, array{qty: int, discount: int}>
     */
    public static function invoicedByLine(Quotation $quotation): array
    {
        $out = [];

        $links = QuotationLink::withoutGlobalScope('business')->where('quotation_id', $quotation->getKey())
            ->where('kind', QuotationLink::INVOICE)
            ->whereIn('voucher_id', fn ($q) => $q->select('id')->from('vouchers')->where('status', Voucher::POSTED))
            ->get();

        foreach ($links as $link) {
            foreach ((array) $link->lines as $lineId => $taken) {
                $out[$lineId] ??= ['qty' => 0, 'discount' => 0];
                $out[$lineId]['qty'] += (int) ($taken['qty'] ?? 0);
                $out[$lineId]['discount'] += (int) ($taken['discount'] ?? 0);
            }
        }

        return $out;
    }

    /**
     * Bring invoiced_qty and the order status up to date (a reversed sale
     * gives its quantities back). Only orders change.
     */
    public static function refreshProgress(Quotation $quotation): void
    {
        if (! $quotation->isOrder()) {
            return;
        }

        $taken = self::invoicedByLine($quotation);
        $lines = QuotationLine::withoutGlobalScope('business')->where('quotation_id', $quotation->getKey())->get();
        $any = false;
        $all = $lines->isNotEmpty();

        foreach ($lines as $line) {
            $qty = min($line->qtyMilli(), $taken[(string) $line->id]['qty'] ?? 0);
            $text = Num::format($qty, 3);
            if ((string) $line->invoiced_qty !== $text) {
                $line->forceFill(['invoiced_qty' => $text])->save();
            }
            $any = $any || $qty > 0;
            $all = $all && $qty >= $line->qtyMilli();
        }

        $status = $all ? Quotation::INVOICED : ($any ? Quotation::PART_INVOICED : Quotation::ORDERED);

        if ($status !== $quotation->status) {
            $old = $quotation->status;
            $quotation->forceFill(['status' => $status])->save();
            Audit::record('core.sales.quotation.progress', $quotation,
                summary: __('quotations.audit.progress', ['number' => $quotation->displayNumber(), 'status' => __('quotations.options.status.'.$status, [], 'bn')], 'bn'),
                changes: ['status' => [$old, $status]], business: (string) $quotation->business_id, actorType: 'system');
        }
    }

    /** Posted advances on an order, in paisa. */
    public static function advancePaisa(Quotation $quotation): int
    {
        return (int) QuotationLink::withoutGlobalScope('business')->where('quotation_id', $quotation->getKey())
            ->where('kind', QuotationLink::ADVANCE)
            ->whereIn('voucher_id', fn ($q) => $q->select('id')->from('vouchers')->where('status', Voucher::POSTED))
            ->sum('amount_paisa');
    }

    /**
     * The party of the order: the one picked, else the prospect becomes one
     * (customer role); an active party with the same mobile is used instead
     * of making a second one.
     */
    public static function ensureParty(Business $business, Quotation $quotation): string
    {
        $businessId = (string) $business->getKey();

        if ($quotation->party_id) {
            $party = Party::withoutGlobalScope('business')->where('business_id', $businessId)->with('roles')->find($quotation->party_id);
            if (! $party) {
                throw new QuotationException('party_missing', [], 'party_id');
            }
            if (! in_array('customer', $party->roleKeys(), true)) {
                $party->roles()->create(['role_key' => 'customer']);
            }

            return (string) $party->id;
        }

        if (blank($quotation->prospect_name)) {
            throw new QuotationException('customer_required', [], 'party_id');
        }

        $party = filled($quotation->prospect_mobile)
            ? Party::withoutGlobalScope('business')->where('business_id', $businessId)->where('status', Party::ACTIVE)->where('mobile', $quotation->prospect_mobile)->with('roles')->first()
            : null;

        if ($party) {
            if (! in_array('customer', $party->roleKeys(), true)) {
                $party->roles()->create(['role_key' => 'customer']);
            }

            return (string) $party->id;
        }

        $party = new Party(['name' => (string) $quotation->prospect_name, 'mobile' => $quotation->prospect_mobile]);
        $party->business_id = $businessId;
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);
        Audit::record('core.party.party.created', $party, summary: __('quotations.audit.party_added', ['name' => $party->name, 'number' => $quotation->number], 'bn'), business: $business);

        return (string) $party->id;
    }

    private static function locked(Quotation $quotation): Quotation
    {
        return Quotation::withoutGlobalScope('business')->where('business_id', $quotation->business_id)->lockForUpdate()->findOrFail($quotation->getKey());
    }

    /** @param  callable(Quotation): bool  $allowed */
    private static function move(Quotation $quotation, callable $allowed, string $to, array $fill, string $event, ?string $userId, ?string $reason = null): void
    {
        DB::transaction(function () use ($quotation, $allowed, $to, $fill, $event, $userId, $reason) {
            $row = self::locked($quotation);

            if (! $allowed($row)) {
                throw new QuotationException('cannot_'.$event, ['status' => __('quotations.options.status.'.$row->status)], 'status');
            }

            $old = $row->status;
            $row->forceFill(['status' => $to, 'updated_by' => $userId, ...$fill])->save();

            Audit::record('core.sales.quotation.'.$event, $row,
                summary: __('quotations.audit.'.$event, ['number' => $row->displayNumber()], 'bn'),
                changes: ['status' => [$old, $to]],
                meta: array_filter(['reason' => $reason]), business: (string) $row->business_id);

            $quotation->setRawAttributes($row->getAttributes(), true);
        });
    }

    private static function diff(array $before, array $after): array
    {
        $out = [];
        foreach ($after as $key => $value) {
            $old = $before[$key] ?? null;
            $old = $old instanceof \DateTimeInterface ? $old->format('Y-m-d') : $old;
            $new = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
            if ((string) $old !== (string) $new) {
                $out[$key] = [$old, $new];
            }
        }

        return $out;
    }
}
