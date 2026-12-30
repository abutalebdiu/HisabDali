<?php

namespace App\Modules\Listings\Support;

use App\Models\Business;
use App\Modules\BigListings\Support\BigTerms;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\OnlineStock\Support\Allotments;
use App\Modules\OnlineStock\Support\OnlineStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * M15.12 Keeps the copied price and stock of the listings, and whether a
 * live one is held, in line with the product: "stock শূন্য হলে নিজে থেকে বন্ধ,
 * stock এলে আবার live; basic পণ্য বন্ধ বা মুছলে listing নিজে থেকে বন্ধ".
 *
 * touched() is called wherever stock, online quantities, a product or a
 * price list changes (StockService, Allotments, Reservations, Item, price
 * lists). It works after the change is saved and never stops it. run() goes
 * over every live listing at night, for price lists that begin or end by
 * date, licences that ended and new rules. Added by hand (batch 12).
 */
final class ListingRefresh
{
    private static ?bool $ready = null;

    /** @var array<string, array<string, true>|null> business id => item ids waiting for the commit (null = all) */
    private static array $waiting = [];

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('online_listing_photos');
    }

    /** @param  list<string>|null  $itemIds  null = every product of the business */
    public static function touched(Business|string $business, ?array $itemIds = null): void
    {
        if (! self::ready() || $itemIds === []) {
            return;
        }

        $id = $business instanceof Business ? (string) $business->getKey() : $business;
        $first = ! array_key_exists($id, self::$waiting);

        if ($itemIds === null || ($first ? [] : self::$waiting[$id]) === null) {
            self::$waiting[$id] = null;
        } else {
            self::$waiting[$id] = ($first ? [] : self::$waiting[$id]) + array_fill_keys(array_map(strval(...), $itemIds), true);
        }

        // One pass for many changes in one transaction. A rolled back change leaves the list as it was: the next pass takes it along.
        DB::afterCommit(function () use ($id) {
            if (! array_key_exists($id, self::$waiting)) {
                return;
            }

            $items = self::$waiting[$id];
            unset(self::$waiting[$id]);

            try {
                self::items($id, $items === null ? null : array_map(strval(...), array_keys($items)));
            } catch (Throwable $e) {
                Log::warning('Listings not refreshed', ['business_id' => $id, 'error' => $e->getMessage()]);
            }
        });
    }

    /** What a product is has changed (M83.05, batch 46): its listings are asked again by the admin's rules too, after the work is done. */
    public static function rules(string $businessId, string $itemId): void
    {
        DB::afterCommit(function () use ($businessId, $itemId) {
            try {
                self::ready() && self::items($businessId, [$itemId], true);
            } catch (Throwable $e) {
                Log::warning('Listings not refreshed', ['business_id' => $businessId, 'error' => $e->getMessage()]);
            }
        });
    }

    /** Refresh the listings that sell these products. @param list<string>|null $itemIds */
    public static function items(string $businessId, ?array $itemIds, bool $withRules = false): int
    {
        $ids = OnlineListingVariant::withoutGlobalScope('business')->where('business_id', $businessId)
            ->when($itemIds !== null, fn ($q) => $q->whereIn('item_id', $itemIds))->distinct()->pluck('online_listing_id')->all();

        if ($ids === [] || ($business = Business::query()->find($businessId)) === null) {
            return 0;
        }

        foreach (OnlineListing::query()->withoutGlobalScope('business')->whereKey($ids)->get() as $listing) {
            self::listing($business, $listing, $withRules);
        }

        return count($ids);
    }

    /** Work out one listing again: price and stock of its rows, its lowest price, and why it is held. */
    public static function listing(Business $business, OnlineListing $listing, bool $withRules = false): void
    {
        // Batch 17 (M15.14): a vehicle or machine has no stock and no rows; its days and its price say whether it is shown.
        if ($listing->isBig()) {
            self::keep($listing, BigTerms::look($listing, self::forbidden($business, $listing, $withRules)));

            return;
        }

        $variants = $listing->variants()->with(['item.baseUnit', 'item.packUnit', 'unit'])->get();
        $numbers = OnlineStock::numbers($business, $variants->pluck('item_id')->map(strval(...))->unique()->values()->all(), (string) $listing->stock_location_id);
        $usable = false;
        $prices = [];
        $stocked = false;

        foreach ($variants as $variant) {
            $ok = Allotments::usable($variant->item);
            // The price the shop's lists sort by is today's, with an offer (M21.02); then the usual one is kept beside it.
            $usual = $ok ? ListingPrices::base($business, $variant) : null;
            [$price] = ListingPrices::today($variant, $usual);
            $before = $price === $usual ? null : $usual;
            $have = $price !== null && ListingStock::orderable($business, $listing, $variant, $numbers) > 0;
            $usable = $usable || $ok;
            $stocked = $stocked || $have;

            if ($price !== null) {
                $prices[] = $price;
            }

            if ($variant->price_now_paisa !== $price || $variant->price_before_paisa !== $before || $variant->in_stock !== $have) {
                $variant->forceFill(['price_now_paisa' => $price, 'price_before_paisa' => $before, 'in_stock' => $have])->saveQuietly();
            }
        }

        $hold = match (true) {
            ! $usable => 'item',
            $prices === [] => 'price',
            // Only a pass with the rules may take this one off: it asks licences and the admin's list.
            self::forbidden($business, $listing, $withRules) => 'rule',
            ! $stocked => 'stock',
            default => null,
        };
        self::keep($listing, ['price_paisa' => $prices === [] ? null : min($prices), 'hold_reason' => $listing->isLive() ? $hold : null]);
    }

    private static function forbidden(Business $business, OnlineListing $listing, bool $withRules): bool
    {
        return $withRules ? $listing->isLive() && ListingStatus::verdict($business, $listing)->isBlocked() && self::blockedByProduct($business, $listing) : $listing->hold_reason === 'rule';
    }

    /** @param array{price_paisa: ?int, hold_reason: ?string} $new */
    private static function keep(OnlineListing $listing, array $new): void
    {
        if ($listing->price_paisa !== $new['price_paisa'] || $listing->hold_reason !== $new['hold_reason']) {
            $listing->forceFill($new);
            // The list order "last changed" is for the seller's own edits.
            $listing->timestamps = false;
            $listing->saveQuietly();
            $listing->timestamps = true;
            PublicListings::forget();
        }
    }

    /** The nightly pass over every live listing. */
    public static function run(): int
    {
        if (! self::ready()) {
            return 0;
        }

        $done = 0;
        OnlineListing::query()->withoutGlobalScope('business')->where('status', OnlineListing::LIVE)->with('business')
            ->chunkById(200, function ($listings) use (&$done) {
                foreach ($listings as $listing) {
                    if ($listing->business === null) {
                        continue;
                    }

                    try {
                        self::listing($listing->business, $listing, withRules: true);
                        $done++;
                    } catch (Throwable $e) {
                        Log::warning('Listing not refreshed', ['listing_id' => $listing->getKey(), 'error' => $e->getMessage()]);
                    }
                }
            });

        return $done;
    }

    /** The product itself is not allowed, not only its seller: a seller who may not sell is left out by PublicListings. */
    private static function blockedByProduct(Business $business, OnlineListing $listing): bool
    {
        foreach (ListingStatus::verdict($business, $listing)->reasons as $reason) {
            if (! str_starts_with($reason['code'], 'seller_') && $reason['code'] !== 'review') {
                return true;
            }
        }

        return false;
    }
}
