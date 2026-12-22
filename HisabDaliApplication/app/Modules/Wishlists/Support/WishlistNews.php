<?php

namespace App\Modules\Wishlists\Support;

use App\Models\User;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Wishlists\Models\WishlistItem;
use App\Support\Site\ShopCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M16.04 News of saved products, in the app only (wishlist.news): cheaper by
 * drop_percent or more than when it was saved or last told of, or there
 * again after it was sold out. Each person has a switch, and hears of one
 * product at most once in quiet_hours (a day); what came in between is told
 * after that when it is still true. Added by hand (batch 17).
 */
final class WishlistNews
{
    /** Does this person want to hear it? */
    public static function wanted(User $user): bool
    {
        return ! DB::table('wishlist_stops')->where('user_id', $user->getKey())->exists();
    }

    public static function set(User $user, bool $on): void
    {
        $on ? DB::table('wishlist_stops')->where('user_id', $user->getKey())->delete()
            : DB::table('wishlist_stops')->insertOrIgnore(['user_id' => $user->getKey(), 'created_at' => now()]);
    }

    /** The hourly job. @return int how many people were told something */
    public static function run(): int
    {
        // Sold out now: its return is news later, whoever listens then.
        DB::update("UPDATE wishlist_items SET was_out = true FROM online_listings l WHERE l.id = wishlist_items.online_listing_id AND l.status = ? AND l.hold_reason = 'stock' AND NOT wishlist_items.was_out", [OnlineListing::LIVE]);

        if (WishlistSettings::get('tell_news') < 1) {
            return 0;
        }

        $sent = 0;
        $keep = 100 - WishlistSettings::get('drop_percent');
        WishlistItem::query()->select('wishlist_items.*')->join('online_listings as l', 'l.id', '=', 'wishlist_items.online_listing_id')
            ->where('l.status', OnlineListing::LIVE)->whereNull('l.hold_reason')->whereNotNull('l.price_paisa')->whereIn('l.business_id', PublicListings::sellerIds())
            ->where(fn ($q) => $q->where('wishlist_items.was_out', true)->orWhereRaw('l.price_paisa * 100 <= coalesce(wishlist_items.told_paisa, wishlist_items.price_paisa) * ?', [$keep]))
            ->where(fn ($q) => $q->whereNull('wishlist_items.told_at')->orWhere('wishlist_items.told_at', '<=', now()->subHours(WishlistSettings::get('quiet_hours'))))
            ->whereNotIn('wishlist_items.user_id', DB::table('wishlist_stops')->select('user_id'))
            ->with('listing')->chunkById(300, function ($items) use (&$sent, $keep) {
                foreach ($items as $item) {
                    $sent += self::tell($item, $keep) ? 1 : 0;
                }
            }, 'wishlist_items.id', 'id');

        return $sent;
    }

    private static function tell(WishlistItem $item, int $keep): bool
    {
        $now = (int) $item->listing->price_paisa;
        $before = $item->told_paisa ?? $item->price_paisa;
        $cheaper = $before !== null && $now * 100 <= $before * $keep;
        $key = $cheaper ? 'cheaper' : 'back';
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            $fill = ['product' => $item->listing->title($locale), 'now' => self::taka($now, $locale), 'before' => self::taka((int) $before, $locale)];
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('wishlist.notice.'.$key.'.'.$part, $fill, $locale), '{}', '()');
            }
        }

        try {
            $told = Notify::send(null, [(string) $item->user_id], 'wishlist.news', $texts + ['_dedupe' => $item->getKey().':'.now()->timestamp], route('shop.show', $item->slug, absolute: false)) > 0;
        } catch (Throwable $e) {
            Log::warning('wishlists.notice failed', ['item' => $item->getKey(), 'error' => $e->getMessage()]);

            return false;
        }

        $item->forceFill(['told_at' => now(), 'was_out' => false] + ($cheaper ? ['told_paisa' => $now] : []))->save();

        return $told;
    }

    /** Money in the digits of the reader's language. */
    private static function taka(int $paisa, string $locale): string
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            return ShopCatalog::taka($paisa);
        } finally {
            app()->setLocale($was);
        }
    }
}
