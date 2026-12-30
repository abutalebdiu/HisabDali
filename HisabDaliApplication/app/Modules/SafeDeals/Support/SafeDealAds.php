<?php

namespace App\Modules\SafeDeals\Support;

use App\Models\User;
use App\Modules\AdBoosts\Support\AdBoostException;
use App\Modules\AdBoosts\Support\AdLife;
use App\Modules\AdChats\Models\AdOffer;
use App\Modules\AdChats\Support\AdChats;
use App\Modules\AdChats\Support\AdContacts;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\IdentityChecks\Support\Identity;
use App\Modules\Privacy\Support\Age;
use App\Modules\SafeDeals\Models\SafeDeal;
use Illuminate\Support\Facades\DB;

/**
 * M80.18 Safe deals and the ad they are about: which ads can have one and for
 * which price, that an ad is reserved while one deal has it, that it is given
 * free or sold in the end, and what happens to a deal when an admin takes the
 * ad down. Added by hand (batch 48).
 */
final class SafeDealAds
{
    /** What the box on the page of the ad shows; null = nothing at all. @return array{price: int, fee: int, deal: ?SafeDeal, first: bool, reserved: bool}|null */
    public static function box(?User $user, Ad $ad): ?array
    {
        if (! SafeDealGate::open() || self::whyNotAd($ad) !== null) {
            return null;
        }

        $why = AdContacts::whyNot($user, $ad);

        if ($why !== null && ! in_array($why, ['login', 'prove', 'age'], true)) {
            return null;
        }

        $price = self::price($why === null ? $user : null, $ad)['paisa'];

        if ($price === null || self::whyNotPrice($price) !== null) {
            return null;
        }

        return [
            'price' => $price, 'fee' => SafeDealSettings::fee($price), 'first' => $why !== null, 'reserved' => $ad->reserved_at !== null,
            'deal' => $why === null ? SafeDeal::query()->running()->where('ad_id', $ad->getKey())->where('buyer_id', $user?->getKey())->first() : null,
        ];
    }

    /** Why this ad takes no safe deal whoever asks (lang safe_deals.errors.*), or null. */
    public static function whyNotAd(Ad $ad): ?string
    {
        $main = $ad->category?->parent ?? $ad->category;

        return match (true) {
            // The money would go to a person's own account, not to the shop: ads of a shop have the shop's own way.
            $ad->business_id !== null => 'shop',
            $main === null || in_array($main->key, (array) SafeDealSettings::get('out'), true) => 'category',
            ! in_array($ad->price_type, ['total', 'from'], true) => 'price',
            (bool) $ad->user?->is_minor => 'seller_minor',
            $ad->user !== null && Age::why($ad->user) === Age::ASK => 'seller_age',
            $ad->user?->mobile_verified_at === null => 'seller_prove',
            SafeDealSettings::get('verified') && ! Identity::isVerified((string) $ad->user_id) => 'seller_mark',
            default => null,
        };
    }

    /** Why this buyer may not pay any more (lang safe_deals.errors.*), or null: known as under 18, never asked, or shut out of the ads after the seller said yes. */
    public static function whyNotBuyer(User $user): ?string
    {
        return match (true) {
            $user->is_minor || AdSanction::banOf((string) $user->getKey()) !== null => 'buyer_stopped',
            ! Age::asked($user) => 'buyer_age',
            default => null,
        };
    }

    /** too_small or too_big. */
    public static function whyNotPrice(int $paisa): ?string
    {
        return match (true) {
            $paisa < (int) SafeDealSettings::get('min_taka') * 100 => 'too_small',
            $paisa > (int) SafeDealSettings::get('max_taka') * 100 => 'too_big',
            default => null,
        };
    }

    /** The price the two agreed on in their talk, else that of the ad; "from" is only where a price begins. @return array{paisa: ?int, offer: ?AdOffer} */
    public static function price(?User $user, Ad $ad): array
    {
        $chat = $user === null ? null : AdChats::about($user, $ad);
        $offer = $chat?->offers()->where('state', AdOffer::YES)->first();

        return $offer !== null ? ['paisa' => $offer->agreedPaisa(), 'offer' => $offer] : ['paisa' => $ad->price_type === 'total' ? $ad->price_paisa : null, 'offer' => null];
    }

    /** A deal has this ad now: it cannot be changed, ended or sold beside it. */
    public static function isTaken(string $adId): bool
    {
        return SafeDeal::query()->where('ad_id', $adId)->whereIn('state', SafeDeal::TAKING)->exists();
    }

    /** With the row of the ad locked. */
    public static function reserve(Ad $ad): void
    {
        DB::table('ads')->where('id', $ad->getKey())->update(['reserved_at' => now()]);
    }

    public static function free(?string $adId): void
    {
        $adId === null || DB::table('ads')->where('id', $adId)->update(['reserved_at' => null]);
    }

    /** The deal is done: the ad is sold for what the seller got for the thing. One that an admin took down stays as it is. */
    public static function sold(SafeDeal $deal, int $paisa): void
    {
        self::free($deal->ad_id);
        $ad = $deal->ad_id === null ? null : Ad::query()->find($deal->ad_id);

        if ($ad !== null && in_array($ad->state, AdLife::SELLABLE, true)) {
            try {
                AdLife::sold($ad, $paisa);
            } catch (AdBoostException) {
                // Somebody moved it a moment ago: the money of the deal does not wait for that.
            }
        }
    }

    /** From the ad's own listener, its row is locked: taken down, over or sold. A deal without money ends; one with money goes on. */
    public static function stateChanged(Ad $ad): void
    {
        if (in_array($ad->state, [Ad::REJECTED, Ad::SOLD, Ad::CLOSED, Ad::DRAFT, Ad::FIX], true)) {
            SafeDeals::endOfAd((string) $ad->getKey());
        }
    }
}
