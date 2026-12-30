<?php

namespace App\Modules\Storefront\Support;

use App\Models\Business;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SellerOrders\Models\SellerDeliveryRule;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Sellers\Models\SellerStore;
use App\Support\Site\Locations;
use App\Support\Site\Unions;
use App\Support\Site\Upazilas;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * M16.02, M16.06 What the shop's lists ask about the sellers: where each one
 * is, what kind of seller it is, its names and how far it sends. Kept
 * together for a minute, so a list of products asks the database for its
 * products only; forgotten when a seller saves the store page or the
 * delivery page.
 *
 * reaches() gives the same answer as DeliveryOptions (M15.06), which the
 * product page, the bag and the order ask again for the one seller: a
 * product gets to a buyer when the seller can send it there, or when it can
 * be picked up and the buyer is in the seller's own district. Added by hand
 * (batch 13).
 */
final class ShopSellers
{
    // The number goes up when a row holds something new, so old rows are not read as new ones.
    private const CACHE = 'storefront.sellers.2';

    /** Another division, or not known (byDistance). */
    public const FAR = 4;

    /**
     * Every seller with something on sale.
     *
     * @return array<string, array{district: ?string, upazila: ?string, union: ?string, kind: ?string, names: list<string>, sends: bool, widest: string, not_served: list<string>, pickup: bool}> by business id
     */
    public static function all(): array
    {
        $ids = PublicListings::sellerIds();
        $for = md5(implode(',', $ids));
        // memo: a page asks many times.
        $kept = Cache::memo()->get(self::CACHE);

        if (is_array($kept) && ($kept['for'] ?? null) === $for) {
            return $kept['sellers'];
        }

        $sellers = self::read($ids);
        Cache::memo()->put(self::CACHE, ['for' => $for, 'sellers' => $sellers], max(1, (int) StorefrontSettings::get('counts_cache_seconds')));

        return $sellers;
    }

    /** One seller, read now when it is not among those kept. @return array<string, mixed> */
    public static function one(string $businessId): array
    {
        return self::all()[$businessId] ?? self::read([$businessId])[$businessId] ?? self::blank();
    }

    /** Watch what the kept rows are made of. Called once by AppServiceProvider. */
    public static function register(): void
    {
        foreach ([SellerStore::class, SellerDeliveryRule::class, SellerProfile::class] as $model) {
            $model::saved(fn () => self::forget());
        }
        Business::updated(fn () => self::forget());
    }

    /** After the change is saved, so nobody keeps the old rows again. */
    public static function forget(): void
    {
        DB::afterCommit(fn () => Cache::memo()->forget(self::CACHE));
    }

    /**
     * Whether a product with this sale area gets to a buyer's district.
     *
     * @param  array<string, mixed>  $seller  a row of all()
     * @param  string|null  $tier  Locations::tier() of the two districts, when many sellers are asked
     */
    public static function reaches(array $seller, string $scope, string $buyer, ?string $tier = null): bool
    {
        $from = $seller['district'];

        if (Locations::district($from) === null) {
            return false;
        }

        $tier ??= Locations::tier($from, $buyer);
        $far = fn (string $area) => (int) array_search($area, Locations::SCOPES, true);

        return ($seller['sends'] && $scope !== 'pickup' && $far($tier) <= min($far($scope), $far($seller['widest'])) && ! in_array($buyer, $seller['not_served'], true))
            || ($seller['pickup'] && $from === $buyer);
    }

    /**
     * The sellers a list for one district leaves out, for each sale area.
     *
     * @return array<string, array{in: list<string>, out: list<string>}> by sale area
     */
    public static function byScope(string $buyer): array
    {
        $out = array_fill_keys(Locations::SCOPES, ['in' => [], 'out' => []]);
        $tiers = [];

        foreach (self::all() as $id => $seller) {
            $tier = $tiers[(string) $seller['district']] ??= Locations::district($seller['district']) === null ? 'country' : Locations::tier($seller['district'], $buyer);

            foreach (Locations::SCOPES as $scope) {
                $out[$scope][self::reaches($seller, $scope, $buyer, $tier) ? 'in' : 'out'][] = (string) $id;
            }
        }

        return $out;
    }

    /**
     * Sellers by how near they are: 0 the buyer's union, 1 the upazila, 2 the
     * district, 3 the division. All others are further (FAR).
     *
     * @return array<int, list<string>>
     */
    public static function byDistance(string $district, ?string $upazila, ?string $union = null): array
    {
        $out = [];

        foreach (self::all() as $id => $seller) {
            $far = self::distance($seller['district'], $seller['upazila'] === null ? [] : [$seller['upazila']], $district, $upazila, $union !== null && $seller['union'] === $union);

            if ($far < self::FAR) {
                $out[$far][] = (string) $id;
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * @param  list<string>|null  $names  names of the seller's upazila
     * @param  bool  $sameUnion  the seller's union has the name of the buyer's; it counts only in the same upazila
     */
    public static function distance(?string $from, ?array $names, string $district, ?string $upazila, bool $sameUnion = false): int
    {
        $seller = Locations::district($from);

        return match (true) {
            $from === $district => ! Locations::sameUpazila($names, $upazila) ? 2 : ($sameUnion ? 0 : 1),
            $seller !== null && $seller['division'] === (Locations::district($district)['division'] ?? null) => 3,
            default => self::FAR,
        };
    }

    /** Ids of the sellers that pass a test. @param callable(array<string, mixed>): bool $test @return list<string> */
    public static function where(callable $test): array
    {
        return array_map(strval(...), array_keys(array_filter(self::all(), $test)));
    }

    /** @param  list<string>  $ids */
    private static function read(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $stores = SellerStore::query()->whereIn('business_id', $ids)->get(['business_id', 'name', 'district', 'upazila', 'union_name', 'has_pickup'])->keyBy('business_id');
        $rules = SellerDeliveryRule::query()->withoutGlobalScope('business')->whereIn('business_id', $ids)->get(['business_id', 'sends', 'widest_scope', 'not_served', 'pickup'])->keyBy('business_id');
        $kinds = SellerProfile::query()->whereIn('business_id', $ids)->pluck('seller_kind', 'business_id');
        $out = [];

        foreach (Business::query()->whereKey($ids)->get(['id', 'name', 'district', 'upazila']) as $business) {
            $id = (string) $business->getKey();
            $store = $stores->get($id);
            // A seller who never saved the page has the usual rules (DeliveryRules::for).
            $rule = $rules->get($id) ?? new SellerDeliveryRule;
            // As PublicListings::seller() gives them, under the names of today.
            $district = $store?->district ?: $business->district;
            $upazila = $store?->upazila ?: $business->upazila;
            $out[$id] = [
                'district' => $district,
                'upazila' => blank($upazila) ? $upazila : Upazilas::current($district, $upazila),
                // Only what the seller wrote on the page of the shop (batch 50).
                'union' => blank($store?->union_name) ? null : Unions::current($district, $upazila, $store->union_name),
                'kind' => isset($kinds[$id]) ? (string) $kinds[$id] : null,
                'names' => array_values(array_unique(array_filter([(string) $store?->name, (string) $business->name]))),
                'sends' => (bool) $rule->sends,
                'widest' => (string) $rule->widest_scope,
                'not_served' => array_values((array) $rule->not_served),
                // The store page keeps it when there is one.
                'pickup' => $store !== null ? (bool) $store->has_pickup : (bool) $rule->pickup,
            ];
        }

        return $out;
    }

    private static function blank(): array
    {
        return ['district' => null, 'upazila' => null, 'union' => null, 'kind' => null, 'names' => [], 'sends' => false, 'widest' => 'country', 'not_served' => [], 'pickup' => false];
    }
}
