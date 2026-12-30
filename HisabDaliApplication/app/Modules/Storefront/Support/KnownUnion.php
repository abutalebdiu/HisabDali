<?php

namespace App\Modules\Storefront\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\User;
use App\Models\Village;
use App\Modules\Profile\Support\ProfileLocation;
use App\Modules\Sellers\Models\SellerStore;
use App\Support\Site\UnionPick;
use App\Support\Site\Upazilas;

/**
 * M16.02, M03.10 (batch 50) The place is asked once: a union that HisabDali
 * knows already is the first value where a shop or an ad has a box for it.
 * It is known from the person's own profile, from the shop's page, or from
 * the plots of a farm when all of them lie in one union. Only a first value:
 * it stands on a page for others once the person has saved the form with it.
 * Added by hand.
 */
final class KnownUnion
{
    /** From the person's profile, when it lies in this upazila. */
    public static function ofProfile(?User $user, ?string $district, ?string $upazila): ?string
    {
        if ($user === null || $district === null || $upazila === null || ! in_array($user->getAttribute('location_level'), [Union::LEVEL, Village::LEVEL], true)) {
            return null;
        }

        // The bar, the filters and the lists of one page all ask.
        $kept = request()->attributes;
        $key = 'known_union.'.md5(implode('|', [$user->getAttribute('location_id'), $district, $upazila]));

        if (! $kept->has($key)) {
            $place = ProfileLocation::current($user);
            $kept->set($key, self::here($place instanceof Village ? $place->parentLocation()?->current() : $place, $district, $upazila));
        }

        return $kept->get($key);
    }

    /** From the profile, else from a business of the person in this upazila. */
    public static function ofPerson(User $user, ?string $district, ?string $upazila): ?string
    {
        if ($district === null || $upazila === null) {
            return null;
        }

        $known = self::ofProfile($user, $district, $upazila);

        foreach ($known !== null ? [] : Business::query()->where('owner_id', $user->getKey())->orderBy('created_at')->limit(5)->get() as $business) {
            $known ??= self::ofStore($business, $district, $upazila) ?? self::ofPlots($business, $district, $upazila);
        }

        return $known;
    }

    /** From the plots of a business, else from its owner's profile. */
    public static function ofBusiness(Business $business, ?string $district, ?string $upazila): ?string
    {
        return $district === null || $upazila === null ? null
            : self::ofPlots($business, $district, $upazila) ?? self::ofProfile(User::query()->find($business->owner_id), $district, $upazila);
    }

    private static function ofStore(Business $business, string $district, string $upazila): ?string
    {
        $store = SellerStore::query()->where('business_id', $business->getKey())->whereNotNull('union_name')->first(['district', 'upazila', 'union_name']);

        return $store === null || $store->district !== $district || Upazilas::current($district, $store->upazila) !== Upazilas::current($district, $upazila) ? null : UnionPick::read($district, $upazila, $store->union_name);
    }

    /** Plots in two unions say nothing about where the shop is. */
    private static function ofPlots(Business $business, string $district, string $upazila): ?string
    {
        $ids = Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('union_id')->distinct()->limit(2)->pluck('union_id');

        return $ids->count() === 1 ? self::here(Union::query()->find($ids->first())?->current(), $district, $upazila) : null;
    }

    private static function here(mixed $union, string $district, string $upazila): ?string
    {
        return $union instanceof Union && (string) Upazila::findByDistrictKey($district, $upazila)?->getKey() === (string) $union->upazila_id
            ? UnionPick::read($district, $upazila, $union->name_bn) : null;
    }
}
