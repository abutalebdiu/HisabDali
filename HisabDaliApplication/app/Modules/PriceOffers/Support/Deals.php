<?php

namespace App\Modules\PriceOffers\Support;

use App\Models\User;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Modules\PriceOffers\Models\PriceOfferLine;
use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * M16.05 The prices a signed-in buyer agreed on and may still use, for the
 * bag (ShopBag) and the checkout. A price counts for exactly the agreed
 * quantity of that row; take() looks again under a lock right before the
 * order is made, used() marks it with the order, so it works once. Added by
 * hand (batch 17).
 */
final class Deals
{
    public static function key(string $variantId, int $qty): string
    {
        return $variantId.'|'.$qty;
    }

    /**
     * All of the signed-in buyer's, the lowest price where there are two.
     *
     * @return array<string, array{line_id: string, variant_id: string, qty: int, qty_text: string, rate_paisa: int, until: Carbon, number: string}>
     */
    public static function live(): array
    {
        $user = Auth::guard('web')->user();
        $out = [];

        foreach ($user instanceof User ? self::lines((string) $user->getKey())->orderByDesc('rate_paisa')->get() : [] as $line) {
            $out[self::key((string) $line->online_listing_variant_id, $line->milli())] = [
                'line_id' => (string) $line->getKey(), 'variant_id' => (string) $line->online_listing_variant_id, 'qty' => $line->milli(), 'qty_text' => $line->qtyText(),
                'rate_paisa' => (int) $line->rate_paisa, 'until' => $line->offer->valid_until, 'number' => (string) $line->offer->number,
            ];
        }

        return $out;
    }

    /**
     * Still good, now, and held until the order is made.
     *
     * @internal only the checkout, inside its transaction
     *
     * @param  list<string>  $lineIds
     *
     * @throws PriceOfferException deal_gone
     */
    public static function take(array $lineIds, string $userId): void
    {
        if ($lineIds === []) {
            return;
        }

        PriceOffer::query()->whereIn('id', PriceOfferLine::query()->whereKey($lineIds)->pluck('price_offer_id')->unique())->orderBy('id')->lockForUpdate()->get();

        if (self::lines($userId)->whereKey($lineIds)->count() !== count(array_unique($lineIds))) {
            throw new PriceOfferException('deal_gone');
        }
    }

    /**
     * The order that used them is there.
     *
     * @internal only the checkout, after take() in the same transaction
     *
     * @param  list<string>  $lineIds
     */
    public static function used(array $lineIds, SellerOrder $order): void
    {
        /** @var Collection<string, Collection<int, PriceOfferLine>> $byOffer */
        $byOffer = PriceOfferLine::query()->whereKey($lineIds)->where('business_id', $order->business_id)->with('offer')->get()->groupBy('price_offer_id');

        foreach ($byOffer as $lines) {
            PriceOffers::ordered($lines->first()->offer, $lines->pluck('id')->map(strval(...))->all(), $order);
        }
    }

    /**
     * The order was called off or refused before the goods left: a price that
     * was agreed for it can be used again, once, while its own time to order
     * is not over. A second order that is called off uses it up. Batch 51.
     *
     * @internal only SellerOrders, in the transaction that closes the order
     */
    public static function follow(SellerOrder $order): void
    {
        if (! in_array($order->state, [SellerOrder::CANCELLED, SellerOrder::REFUSED], true)) {
            return;
        }

        $ids = PriceOfferLine::query()->where('seller_order_id', $order->getKey())->whereNotNull('used_at')->whereNull('back_at')->pluck('price_offer_id')->unique();

        foreach ($ids->isEmpty() ? [] : PriceOffer::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $offer) {
            if ($offer->valid_until->isFuture() && in_array($offer->state, [PriceOffer::AGREED, PriceOffer::DONE], true)) {
                PriceOffers::cameBack($offer, $order);
            }
        }
    }

    /** Agreed, not used, in time. */
    private static function lines(string $userId): Builder
    {
        return PriceOfferLine::query()->where('agreed', true)->whereNull('used_at')->whereNotNull('online_listing_variant_id')->with('offer')
            ->whereHas('offer', fn ($q) => $q->where('user_id', $userId)->where('state', PriceOffer::AGREED)->where('valid_until', '>', now()));
    }
}
