<?php

namespace App\Modules\ShopOffers\Support;

use App\Modules\ShopOffers\Models\ShopOffer;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M21.02 The offers of the sellers whose prices are asked for in this
 * request: every page asks prices many times, so each seller's offers are
 * read once and the days are compared at every question. ListingPrices is
 * the one that asks. Where two offers cover a product the lower price
 * counts, never both. Added by hand (batch 18).
 */
#[Scoped]
final class OfferBook
{
    /** @var array<string, list<array{offer: ShopOffer, from: string, to: string, ids: array<string, true>|null}>> by business; ids null = all products */
    private array $kept = [];

    private static ?bool $ready = null;

    public static function now(): self
    {
        return app(self::class);
    }

    public function forget(): void
    {
        $this->kept = [];
    }

    /**
     * The offer that makes this price lowest today.
     *
     * @return array{offer: ShopOffer, paisa: int}|null
     */
    public function best(string $businessId, string $listingId, int $paisa): ?array
    {
        $today = ShopOffer::today();
        $best = null;

        foreach ($this->of($businessId) as $row) {
            if ($today < $row['from'] || $today > $row['to'] || ($row['ids'] !== null && ! isset($row['ids'][$listingId]))) {
                continue;
            }

            $price = $row['offer']->priceOf($paisa);

            if ($price !== null && ($best === null || $price < $best['paisa'])) {
                $best = ['offer' => $row['offer'], 'paisa' => $price];
            }
        }

        return $best;
    }

    /** Only listings with an offer today (of one fair, when it is given). @param Builder $query over online_listings */
    public static function narrow(Builder $query, ?string $campaignId = null): Builder
    {
        $offers = fn (string $scope) => ShopOffer::query()->withoutGlobalScope('business')->running()->where('scope', $scope)
            ->when($campaignId, fn ($q) => $q->where('shop_campaign_id', $campaignId))->toBase();

        return $query->where('online_listings.kind', 'item')->where(fn ($q) => $q
            ->whereIn('online_listings.business_id', $offers(ShopOffer::ALL)->select('business_id'))
            ->orWhereIn('online_listings.id', DB::table('shop_offer_listings')->whereIn('shop_offer_id', $offers(ShopOffer::LISTINGS)->select('shop_offers.id'))->select('online_listing_id')));
    }

    /** @return list<array{offer: ShopOffer, from: string, to: string, ids: array<string, true>|null}> */
    private function of(string $businessId): array
    {
        if (! (self::$ready ??= Schema::hasTable('shop_offer_listings') ?: null) || ! PromotionSettings::get('offers_on')) {
            return [];
        }

        return $this->kept[$businessId] ??= (function () use ($businessId) {
            $offers = ShopOffer::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereNull('stopped_at')->where('ends_on', '>=', ShopOffer::today())->get();
            $ids = DB::table('shop_offer_listings')->whereIn('shop_offer_id', $offers->where('scope', ShopOffer::LISTINGS)->modelKeys())->get()->groupBy('shop_offer_id');

            return $offers->map(fn (ShopOffer $o) => [
                'offer' => $o, 'from' => $o->starts_on->format('Y-m-d'), 'to' => $o->ends_on->format('Y-m-d'),
                'ids' => $o->scope === ShopOffer::ALL ? null : array_fill_keys(($ids[$o->getKey()] ?? collect())->pluck('online_listing_id')->all(), true),
            ])->values()->all();
        })();
    }
}
