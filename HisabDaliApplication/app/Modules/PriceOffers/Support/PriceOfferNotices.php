<?php

namespace App\Modules\PriceOffers\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Support\Display;
use Illuminate\Support\Facades\Log;
use Throwable;

/** M16.05 Whose turn it is hears it: the shop's people who see price offers (offer.for_seller) and the buyer (offer.for_buyer). A notice that fails undoes nothing. Added by hand (batch 17). */
final class PriceOfferNotices
{
    public static function seller(PriceOffer $offer, string $key): void
    {
        self::send($offer, $offer->business()->first(), null, 'offer.for_seller', 'seller.'.$key, route('panel.price_offers.show', $offer->number, absolute: false));
    }

    public static function buyer(PriceOffer $offer, string $key): void
    {
        if ($offer->user_id !== null) {
            self::send($offer, null, [(string) $offer->user_id], 'offer.for_buyer', 'buyer.'.$key, route('account.offers.show', $offer->number, absolute: false));
        }
    }

    /** @param list<string>|null $userIds */
    private static function send(PriceOffer $offer, ?Business $business, ?array $userIds, string $type, string $key, string $url): void
    {
        if ($business === null && $userIds === null) {
            return;
        }

        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            $fill = ['number' => $offer->number, 'shop' => (string) $offer->business?->name, 'item' => $offer->title($locale), 'hours' => Display::number((int) PriceOfferSettings::get('buy_hours'))];
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('price_offer.notice.'.$key.'.'.$part, $fill, $locale), '{}', '()');
            }
        }

        try {
            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($offer->getKey().':'.$key.':'.$offer->steps()->count(), 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('price_offers.notice failed', ['type' => $type, 'offer' => $offer->number, 'error' => $e->getMessage()]);
        }
    }
}
