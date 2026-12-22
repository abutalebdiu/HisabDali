<?php

namespace App\Modules\PriceOffers\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Modules\PriceOffers\Models\PriceOfferLine;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\Quotations\Support\QuotationPaper;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Quotations\Support\QuotationSettings;
use App\Modules\SellerOrders\Models\SellerOrder;
use Closure;

/**
 * M16.05 The paper of an answer: an ordinary quotation (M12.07) with the
 * lines and prices of the seller's answer, which the buyer opens from the
 * offer. The prices of the offer count for the online order; the quotation
 * follows what happens to it, and is cancelled once the goods are ordered
 * online, so the same goods are not sold twice. Added by hand (batch 17).
 */
final class OfferQuotation
{
    /**
     * Make it, or put new prices on the one there is.
     *
     * @internal only as PriceOffers::answer()'s own step
     */
    public static function make(Business $business, PriceOffer $offer, ?string $userId): void
    {
        $lines = $offer->lines->where('can_give', true)->load('variant');
        $today = QuotationSettings::today();
        $there = $offer->quotation()->first();

        try {
            $quotation = Quotations::save($business, $there?->isEditable() ? $there : null, [
                'doc_kind' => 'quotation', 'party_id' => null, 'prospect_name' => (string) $offer->person_name, 'prospect_mobile' => null,
                'quote_date' => $today, 'valid_until' => max($today, $offer->valid_until->copy()->timezone('Asia/Dhaka')->toDateString()),
                'notes' => __('price_offer.quotation.note', ['number' => $offer->number], 'bn'), 'terms' => QuotationSettings::terms($business) ?: null,
                'items' => $lines->map(fn (PriceOfferLine $l) => [
                    'item_id' => (string) $l->variant->item_id, 'unit_id' => (string) $l->variant->unit_id, 'qty' => (string) $l->qty, 'rate' => Money::toTaka((int) $l->rate_paisa), 'description' => $l->name,
                ])->values()->all(),
            ], $userId);
            Quotations::markSent($quotation, 'link', $userId);
        } catch (QuotationException $e) {
            throw new PriceOfferException('quotation', ['why' => $e->userMessage()], 'quotation');
        }

        $offer->forceFill(['quotation_id' => $quotation->getKey()])->save();
    }

    /** The address the buyer opens it at, while there is something to see. */
    public static function link(PriceOffer $offer): ?string
    {
        $quotation = $offer->quotation;

        return $quotation === null || $quotation->status === Quotation::CANCELLED ? null : QuotationPaper::link($quotation);
    }

    /** The buyer took the answer; the paper is accepted only when they took all of it. */
    public static function agreed(PriceOffer $offer, bool $all): void
    {
        self::follow($offer, fn (Quotation $q) => $all && $q->canAccept() ? Quotations::accept($q, null) : null);
    }

    /** The goods are ordered online. */
    public static function ordered(PriceOffer $offer, SellerOrder $order): void
    {
        self::follow($offer, fn (Quotation $q) => $q->canCancel() ? Quotations::cancel($q, (string) __('price_offer.quotation.ordered', ['order' => $order->number], 'bn'), null) : null);
    }

    /** Refused, withdrawn, past its time, or other prices were agreed. */
    public static function over(PriceOffer $offer, string $why): void
    {
        self::follow($offer, fn (Quotation $q) => $q->canReject() ? Quotations::reject($q, (string) __('price_offer.quotation.'.$why, [], 'bn'), null) : null);
    }

    /** The paper never stops the offer itself. */
    private static function follow(PriceOffer $offer, Closure $do): void
    {
        $quotation = $offer->quotation()->first();

        if ($quotation === null) {
            return;
        }

        try {
            $do($quotation);
        } catch (QuotationException) {
            // The seller moved it on by hand meanwhile (an invoice from it): it stays as it is.
        }
    }
}
