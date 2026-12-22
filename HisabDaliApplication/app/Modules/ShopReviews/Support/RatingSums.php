<?php

namespace App\Modules\ShopReviews\Support;

use App\Models\Business;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\ShopReviews\Models\RatingSum;
use App\Modules\ShopReviews\Models\SellerRating;
use App\Modules\ShopReviews\Models\ShopReview;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M20.03 The added stars of a product and of a shop. Counted again from the
 * reviews themselves at every change, under one lock for each shop, so they
 * can never drift. The written rule (shop_review.rules): a hidden review's
 * stars stay in the average, unless it was about another product.
 * Added by hand (batch 17).
 */
final class RatingSums
{
    private const ANY = 'shop_reviews.any';

    /** Only inside a transaction, before any row of the shop's reviews is read to be changed. */
    public static function lock(string $businessId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['rating_sums.'.$businessId]);
    }

    /** Count one product again (null: only the seller's own stars changed) and its shop. The caller holds lock(). */
    public static function work(string $businessId, ?string $listingId): void
    {
        if ($listingId !== null) {
            self::put($businessId, $listingId, self::count(ShopReview::query()->toBase()->where('online_listing_id', $listingId)));
        }

        $seller = SellerRating::query()->toBase()->where('business_id', $businessId)
            ->selectRaw('count(*) as ratings, coalesce(sum(as_described), 0) as as_described, coalesce(sum(sending), 0) as sending, coalesce(sum(talking), 0) as talking')->first();
        self::put($businessId, null, self::count(ShopReview::query()->toBase()->where('business_id', $businessId)) + array_map(intval(...), (array) $seller));
        DB::afterCommit(fn () => Cache::forget(self::ANY));
    }

    public static function ofListing(OnlineListing $listing): RatingSum
    {
        return RatingSum::query()->where('online_listing_id', $listing->getKey())->first() ?? new RatingSum;
    }

    public static function ofShop(Business|string $business): RatingSum
    {
        return RatingSum::query()->where('business_id', $business instanceof Business ? $business->getKey() : $business)->whereNull('online_listing_id')->first() ?? new RatingSum;
    }

    /** Is there a product with enough reviews to put "best rated" in order? Kept for a minute. */
    public static function any(): bool
    {
        return (bool) Cache::remember(self::ANY, 60, fn () => Schema::hasTable('rating_sums')
            && RatingSum::query()->whereNotNull('online_listing_id')->where('reviews', '>=', max(1, (int) ReviewSettings::get('shown_from')))->exists() ? 1 : 0);
    }

    /** All of HisabDali, for the page with the rules. @return array{reviews: int, hidden: array<string, int>} */
    public static function everywhere(): array
    {
        $hidden = ShopReview::query()->toBase()->whereNotNull('hidden_at')->groupBy('hidden_reason')->selectRaw('hidden_reason, count(*) as n')->pluck('n', 'hidden_reason');

        return ['reviews' => ShopReview::query()->count(), 'hidden' => array_map(fn (string $r) => (int) ($hidden[$r] ?? 0), array_combine(ShopReview::REASONS, ShopReview::REASONS))];
    }

    /** @return array<string, int> */
    private static function count(Builder $reviews): array
    {
        $out = ShopReview::NOT_COUNTED;
        $in = '(hidden_reason is null or hidden_reason not in ('.implode(', ', array_fill(0, count($out), '?')).'))';
        $reviews->selectRaw('count(*) filter (where hidden_at is not null) as hidden')
            ->selectRaw("count(*) filter (where {$in}) as reviews", $out)->selectRaw("coalesce(sum(stars) filter (where {$in}), 0) as stars", $out);

        foreach (range(1, 5) as $n) {
            $reviews->selectRaw("count(*) filter (where stars = {$n} and {$in}) as s{$n}", $out);
        }

        return array_map(intval(...), (array) $reviews->first());
    }

    /** @param array<string, int> $figures */
    private static function put(string $businessId, ?string $listingId, array $figures): void
    {
        $row = RatingSum::query()->where('business_id', $businessId)->where('online_listing_id', $listingId)->first() ?? new RatingSum;
        $row->forceFill(['business_id' => $businessId, 'online_listing_id' => $listingId] + $figures)->save();
    }
}
