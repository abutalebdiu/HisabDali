<?php

namespace App\Modules\Wishlists\Support;

use App\Models\User;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Storefront\Support\ShopSellers;
use App\Modules\Wishlists\Models\WishlistItem;
use App\Support\Site\SampleCatalog;
use App\Support\Site\ShopCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M16.04 Where saved products are kept. A visitor's are in the session (the
 * addresses, and beside them the price of that day). A signed-in person's
 * are in wishlist_items, the same on every device; what a visitor saved
 * before signing in moves over the first time it is asked for, as the bag
 * does (ShopOrders\Support\Cart). Added by hand (batch 17).
 */
final class Wishlist
{
    public const SESSION = 'shop.wishlist';

    private const PRICES = 'shop.wishlist_prices';

    /** The list is asked for by every card of a page: read once for a request. */
    private const MEMO = 'wishlist.slugs';

    /** What a saved product can be now. */
    public const ON_SALE = 'on_sale';

    public const SOLD_OUT = 'sold_out';

    public const NOT_SOLD = 'not_sold';

    /** @return list<string> addresses, the oldest first */
    public static function slugs(): array
    {
        $memo = request()->attributes;

        if (! $memo->has(self::MEMO)) {
            $user = self::user();
            $user === null || self::bringOver($user);
            $memo->set(self::MEMO, $user === null ? array_values((array) session(self::SESSION, []))
                : WishlistItem::query()->where('user_id', $user->getKey())->orderBy('created_at')->orderBy('id')->pluck('slug')->all());
        }

        return $memo->get(self::MEMO);
    }

    public static function has(string $slug): bool
    {
        return in_array($slug, self::slugs(), true);
    }

    public static function count(): int
    {
        return count(self::slugs());
    }

    /**
     * Save it, or take it off when it is there. One that is not sold any
     * more can still be taken off.
     *
     * @return string added, removed, full or gone
     */
    public static function toggle(string $slug): string
    {
        $user = self::user();

        if (self::has($slug)) {
            $user === null
                ? session([self::SESSION => array_values(array_diff(self::slugs(), [$slug])), self::PRICES => array_diff_key((array) session(self::PRICES, []), [$slug => 0])])
                : WishlistItem::query()->where('user_id', $user->getKey())->where('slug', $slug)->delete();
            self::forgetMemo();

            return 'removed';
        }

        $product = ShopCatalog::find($slug);

        if ($product === null) {
            return 'gone';
        }

        if (self::count() >= WishlistSettings::get('max')) {
            return 'full';
        }

        $user === null
            ? session([self::SESSION => [...self::slugs(), $slug], self::PRICES => array_replace((array) session(self::PRICES, []), [$slug => (int) $product['price_paisa']])])
            : self::keep($user, $slug, $product['id'], (string) $product['name']['bn'], (int) $product['price_paisa']);
        self::forgetMemo();

        return 'added';
    }

    /**
     * The list as the page shows it, the newest first: the product as its
     * card needs it (null when it is not on sale now), its price then, and
     * what it is now.
     *
     * @return list<array{slug: string, name: string, product: ?array<string, mixed>, then: ?int, now: string}>
     */
    public static function rows(): array
    {
        $slugs = array_reverse(self::slugs());
        $items = ($user = self::user()) === null ? collect() : WishlistItem::query()->where('user_id', $user->getKey())->get()->keyBy('slug');
        $prices = (array) session(self::PRICES, []);
        $listings = self::listings($slugs);
        $products = self::products($listings->keys()->all());

        return array_map(function (string $slug) use ($items, $prices, $listings, $products) {
            $listing = $listings->get($slug);
            // Only a sample is asked for by itself.
            $product = $listing === null ? ShopCatalog::find($slug) : $products[$slug] ?? null;
            $then = $items->get($slug)?->price_paisa ?? ((int) ($prices[$slug] ?? 0) ?: null);

            return [
                'slug' => $slug,
                'name' => (string) match (true) {
                    $product !== null => SampleCatalog::t($product['name']),
                    $listing !== null => $listing->title(),
                    default => $items->get($slug)?->name ?? '',
                },
                'product' => $product,
                'then' => $then,
                'now' => match (true) {
                    $product !== null => self::ON_SALE,
                    $listing !== null && $listing->isLive() && $listing->hold_reason === 'stock' && in_array((string) $listing->business_id, PublicListings::sellerIds(), true) => self::SOLD_OUT,
                    default => self::NOT_SOLD,
                },
            ];
        }, $slugs);
    }

    /** How many people with an account keep it; who they are, the seller never learns. */
    public static function countOf(OnlineListing $listing): int
    {
        return WishlistItem::query()->where('online_listing_id', $listing->getKey())->count();
    }

    /** The account is deleted (AccountDeletion, inside its transaction). */
    public static function forget(User $user): void
    {
        DB::table('wishlist_items')->where('user_id', $user->getKey())->delete();
        DB::table('wishlist_stops')->where('user_id', $user->getKey())->delete();
    }

    // ---------------------------------------------------------------- inside

    /** What was saved in this browser before signing in, as far as there is room; the price of that day comes along. */
    private static function bringOver(User $user): void
    {
        $slugs = (array) session(self::SESSION, []);

        if ($slugs === []) {
            return;
        }

        $prices = (array) session(self::PRICES, []);
        $have = WishlistItem::query()->where('user_id', $user->getKey())->pluck('slug')->all();
        $listings = self::listings($slugs);
        $room = max(0, WishlistSettings::get('max') - count($have));

        foreach (array_slice(array_values(array_diff(array_filter($slugs, is_string(...)), $have)), 0, $room) as $slug) {
            $listing = $listings->get($slug);
            $sample = $listing === null ? ShopCatalog::find($slug) : null;

            if ($listing !== null || $sample !== null) {
                self::keep($user, $slug, $listing?->getKey(), (string) ($listing->name ?? $sample['name']['bn']), isset($prices[$slug]) ? (int) $prices[$slug] : ($listing->price_paisa ?? $sample['price_paisa']));
            }
        }

        session()->forget([self::SESSION, self::PRICES]);
    }

    private static function keep(User $user, string $slug, ?string $listingId, string $name, ?int $paisa): void
    {
        // One statement, so two devices saving the same product at once never clash.
        DB::table('wishlist_items')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'user_id' => $user->getKey(), 'slug' => $slug, 'online_listing_id' => $listingId, 'name' => mb_substr($name, 0, 160),
            // A vehicle whose price is to be talked about has none.
            'price_paisa' => $paisa ?: null,
            'was_out' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param list<string> $slugs @return Collection<string, OnlineListing> also those not on sale */
    private static function listings(array $slugs): Collection
    {
        return $slugs === [] || ! Schema::hasTable('online_listings') ? collect() : OnlineListing::query()->withoutGlobalScope('business')->whereIn('slug', $slugs)->get()->keyBy('slug');
    }

    /** Those on sale as their cards need them; the seller of several is looked up once. @param list<string> $slugs @return array<string, array<string, mixed>> */
    private static function products(array $slugs): array
    {
        $sellers = [];
        $out = [];

        foreach ($slugs === [] ? [] : PublicListings::query()->whereIn('online_listings.slug', $slugs)->get() as $listing) {
            $id = (string) $listing->business_id;
            $sellers[$id] ??= ShopCatalog::seller(PublicListings::seller($listing->business)) + ['sending' => ShopSellers::one($id)];
            $out[$listing->slug] = ShopCatalog::product($listing, $sellers[$id]);
        }

        return $out;
    }

    private static function forgetMemo(): void
    {
        request()->attributes->remove(self::MEMO);
    }

    private static function user(): ?User
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User ? $user : null;
    }
}
