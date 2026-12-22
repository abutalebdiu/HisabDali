<?php

namespace App\Modules\BigListings\Support;

use App\Modules\BigListings\Models\ListingViewing;
use App\Modules\Listings\Models\OnlineListing;
use App\Support\Site\ShopCatalog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * M15.14 The shop's page of a vehicle or machine, and the seller's number:
 * shown only after a press, to people with an account unless the admin
 * allows everybody, counted once for each visitor and with a limit for a
 * day. Added by hand (batch 17).
 */
final class BigPage
{
    /** Listings whose number this visitor has asked for. */
    private const SEEN = 'shop.big_called';

    /** @param list<array<string, mixed>> $related */
    public static function view(OnlineListing $listing, array $related): View
    {
        $product = ShopCatalog::product($listing);
        $big = $listing->big;
        $user = Auth::guard('web')->user();
        $mobile = BigListings::mobile($big);

        return view('big_listings::site.show', [
            'product' => $product,
            'listing' => $listing,
            'big' => $big,
            'category' => ShopCatalog::category($product['category']),
            'related' => $related,
            // The number is in the page only once it was asked for.
            'mobile' => $mobile !== null && self::maySee() && in_array((string) $listing->getKey(), self::seen(), true) ? $mobile : null,
            'hasMobile' => $mobile !== null,
            'callLogin' => ! self::maySee(),
            'user' => $user,
            'mayAsk' => $user !== null || BigSettings::get('guest_viewings') === 1,
            'isOwn' => $user !== null && Viewings::isOwn($listing, $user),
            'mine' => $user === null ? null : ListingViewing::query()->where('online_listing_id', $listing->getKey())->where('user_id', $user->getKey())->whereNull('over_at')->first(),
            'days' => ViewingTimes::days($big),
            'times' => ViewingTimes::times($big),
        ]);
    }

    /** The visitor presses "call the seller". @throws BigListingException login_first, no_mobile, many_calls */
    public static function call(OnlineListing $listing): void
    {
        if (! self::maySee()) {
            throw new BigListingException('login_first', field: 'call');
        }

        if (BigListings::mobile($listing->big) === null) {
            throw new BigListingException('no_mobile', field: 'call');
        }

        if (in_array((string) $listing->getKey(), self::seen(), true)) {
            return;
        }

        $who = 'big-call:'.(Auth::guard('web')->id() ?? request()->ip());

        if (RateLimiter::tooManyAttempts($who, BigSettings::get('call_per_day'))) {
            throw new BigListingException('many_calls', field: 'call');
        }

        RateLimiter::hit($who, 86400);
        $listing->big->timestamps = false;
        $listing->big->increment('calls');
        session()->push(self::SEEN, (string) $listing->getKey());
    }

    private static function maySee(): bool
    {
        return Auth::guard('web')->check() || BigSettings::get('call_login') === 0;
    }

    /** @return list<string> */
    private static function seen(): array
    {
        return array_values(array_filter((array) session(self::SEEN, []), is_string(...)));
    }
}
