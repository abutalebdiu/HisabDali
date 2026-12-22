<?php

namespace App\Modules\PriceOffers\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\ListingPrices;
use App\Modules\PriceOffers\Models\PriceTalk;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M16.05 Which prices the seller lets buyers talk about: the only writer of price_talks. Added by hand (batch 17). */
final class PriceTalks
{
    /** Rows of a listing a buyer may talk about now, without the seller's secrets. @return Collection<int, OnlineListingVariant> by row id, with talk_min (quantity) */
    public static function openFor(OnlineListing $listing): Collection
    {
        if (! PriceOfferSettings::enabled() || $listing->isBig()) {
            return collect();
        }

        $on = PriceTalk::query()->where('online_listing_id', $listing->getKey())->where('is_on', true)->pluck('min_qty', 'online_listing_variant_id');

        return $listing->variants->filter(fn (OnlineListingVariant $v) => $on->has((string) $v->id))->keyBy(fn ($v) => (string) $v->id)
            ->each(fn (OnlineListingVariant $v) => $v->setAttribute('talk_min', self::least($v, (string) $on[(string) $v->id])));
    }

    /** @return Collection<string, PriceTalk> by row id */
    public static function of(OnlineListing $listing): Collection
    {
        return PriceTalk::query()->where('online_listing_id', $listing->getKey())->get()->keyBy(fn (PriceTalk $t) => (string) $t->online_listing_variant_id);
    }

    public static function on(string $variantId): ?PriceTalk
    {
        return PriceTalk::query()->where('online_listing_variant_id', $variantId)->where('is_on', true)->first();
    }

    /**
     * @param  array<string, array{is_on: bool, min_qty: string, lowest: ?string, auto_accept: bool}>  $rows  by row id; money in taka
     *
     * @throws PriceOfferException
     */
    public static function save(Business $business, OnlineListing $listing, array $rows, ?string $userId): void
    {
        DB::transaction(function () use ($business, $listing, $rows, $userId) {
            $there = self::of($listing);
            $changes = [];

            foreach ($listing->variants as $variant) {
                $id = (string) $variant->id;
                $data = $rows[$id] ?? null;

                if ($data === null) {
                    continue;
                }

                $lowest = filled($data['lowest']) ? Money::toPaisa((string) $data['lowest']) : null;
                $base = ListingPrices::base($business, $variant);

                if ($lowest !== null && $base !== null && $lowest > $base) {
                    throw new PriceOfferException('lowest_high', ['price' => Money::show($base)], 'rows.'.$id.'.lowest');
                }

                if ($data['auto_accept'] && $lowest === null) {
                    throw new PriceOfferException('auto_needs_lowest', [], 'rows.'.$id.'.lowest');
                }

                $talk = $there[$id] ?? new PriceTalk;
                $talk->forceFill([
                    'business_id' => $business->getKey(), 'online_listing_id' => $listing->getKey(), 'online_listing_variant_id' => $id,
                    'is_on' => $data['is_on'], 'min_qty' => $data['min_qty'], 'lowest_paisa' => $lowest, 'auto_accept' => $data['auto_accept'], 'updated_by' => $userId,
                ]);

                foreach (array_intersect_key($talk->getDirty(), array_flip(['is_on', 'min_qty', 'lowest_paisa', 'auto_accept'])) as $key => $value) {
                    $changes[$variant->title().' '.$key] = [$talk->getOriginal($key), $value];
                }

                $talk->save();
            }

            if ($changes !== []) {
                Audit::record('commerce.seller.offer.talk', $listing, summary: __('price_offer.audit.talk', ['name' => $listing->name], 'bn'), changes: $changes, business: $business);
            }
        });
    }

    /** The smallest quantity to talk about, never under the row's own smallest order. */
    private static function least(OnlineListingVariant $variant, string $min): string
    {
        return Num::parse($min, Num::QTY) >= Num::parse((string) $variant->min_order, Num::QTY) ? $min : (string) $variant->min_order;
    }
}
