<?php

namespace App\Modules\Featured\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Sellers\Models\SellerLicence;
use App\Modules\Sellers\Support\ClosedGoods;
use App\Modules\Sellers\Support\Licences;
use App\Modules\Sellers\Support\ListingPolicy;
use App\Modules\Sellers\Support\SellerSettings;

/**
 * M21.03 What may never be put in front (Plan A-03):
 *
 *  - pesticide, by its category, by a rule of blocked products or by its
 *    words: only with a checked licence to ADVERTISE pesticide that is in
 *    date. The licence to sell it is not enough;
 *  - medicine, animal medicine, seed, fertiliser and every other restricted
 *    category (the closed list, or marked by the admin): never;
 *  - the categories the admin ticked in the settings: never.
 *
 * The same for paid and free ones, asked when it is asked for, when it is
 * approved and again when it is shown. Added by hand (batch 18).
 */
final class FeaturedRules
{
    public const PESTICIDE = 'pesticide';

    /** Goods that need one of these licences to be sold. */
    private const NEVER_LICENCES = ['drug', 'vet_drug', 'seed', 'fertilizer'];

    /** null = it may; else no_ad_licence or category. */
    public static function whyNot(Business $business, OnlineListing $listing): ?string
    {
        $categories = self::categories($listing);
        $never = array_map(strval(...), (array) FeaturedSettings::get('never'));

        foreach ($categories as $category) {
            if (in_array((string) $category->getKey(), $never, true)) {
                return 'category';
            }
        }

        // Batch 46 (M83.05): medicine of a pharmacy is never shown forward, whatever its name and category.
        if (ClosedGoods::inListing($business, $listing)) {
            return 'category';
        }

        $kind = self::kind($listing, $categories);

        return match (true) {
            $kind === null => null,
            $kind !== self::PESTICIDE => 'category',
            self::mayAdvertise($business) => null,
            default => 'no_ad_licence',
        };
    }

    /** A checked licence to advertise pesticide, in date today; it covers the whole business. */
    public static function mayAdvertise(Business $business): bool
    {
        return Licences::query($business)->where('licence_type', SellerLicence::PESTICIDE_AD)->valid()->exists();
    }

    /** null = ordinary goods, "pesticide", or "restricted". @param list<ProductCategory> $categories */
    private static function kind(OnlineListing $listing, array $categories): ?string
    {
        $kinds = [];
        $closed = (array) SellerSettings::get('closed_categories');

        foreach ($categories as $category) {
            if ($category->key === self::PESTICIDE) {
                $kinds[] = self::PESTICIDE;
            } elseif ($category->is_restricted || in_array($category->key, $closed, true)) {
                $kinds[] = 'restricted';
            }
        }

        // The admin's rules of blocked products find goods that stand in a wrong category.
        $verdict = ListingPolicy::check(null, ['name' => $listing->name, 'name_en' => $listing->name_en, 'description' => $listing->description, 'category_id' => $listing->category_id]);
        foreach ($verdict->reasons as $reason) {
            if ($reason['licence_type'] === self::PESTICIDE) {
                $kinds[] = self::PESTICIDE;
            } elseif ($reason['code'] === 'blocked' || in_array($reason['licence_type'], self::NEVER_LICENCES, true)) {
                $kinds[] = 'restricted';
            }
        }

        $name = mb_strtolower($listing->name.' '.$listing->name_en);
        foreach ((array) FeaturedSettings::get('pesticide_words') as $word) {
            if (str_contains($name, mb_strtolower((string) $word))) {
                $kinds[] = self::PESTICIDE;
            }
        }

        return in_array('restricted', $kinds, true) ? 'restricted' : ($kinds[0] ?? null);
    }

    /** Its category and the one above. @return list<ProductCategory> */
    private static function categories(OnlineListing $listing): array
    {
        $category = $listing->category()->with('parent')->first();

        return array_values(array_filter([$category, $category?->parent]));
    }
}
