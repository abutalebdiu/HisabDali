<?php

namespace App\Modules\BigListings\Support;

use App\Modules\BigListings\Models\BigListing;
use App\Modules\Listings\Models\OnlineListing;
use App\Support\Display;
use App\Support\Site\SampleCatalog;

/**
 * M15.14 A vehicle or machine in the shape the shop's pages draw
 * (ShopCatalog::product): kind "vehicle" with its year, distance, fuel and
 * condition, a price that may be missing, and no row for the bag. The
 * registration is its covered form only. Added by hand (batch 17).
 */
final class BigCard
{
    /** @param array<string, mixed> $product as ShopCatalog::product() made it for any listing */
    public static function of(array $product, OnlineListing $listing): array
    {
        $big = $listing->big;
        $both = fn (string $key) => ['bn' => (string) __($key, [], 'bn'), 'en' => (string) __($key, [], 'en')];

        return array_replace($product, [
            'kind' => 'vehicle',
            'icon' => (string) ($big?->bigKind?->icon ?: $product['icon']),
            'scope' => 'pickup',
            // Whole taka, as the samples have it; null = the price is settled in a talk.
            'price' => $big?->price_paisa === null ? null : intdiv((int) $big->price_paisa, 100),
            'price_paisa' => (int) $big?->price_paisa,
            'price_from' => false,
            'negotiable' => $big?->price_kind === BigListing::TALK,
            'unit' => ['bn' => 'টি', 'en' => 'piece'],
            'variant_id' => null,
            'rows' => 0,
            'min_order' => null,
            'vehicle' => [
                'year' => $big?->made_year,
                'km' => $big?->km,
                'fuel' => $big?->fuel === null ? null : $both('big_listings.options.fuel.'.$big->fuel),
                'condition' => $big?->condition === null ? null : $both('big_listings.options.condition.'.$big->condition),
                'registration' => $big?->registration_shown,
            ],
        ]);
    }

    /** "২০১৯ · ৮৪,০০০ কিমি", or the condition when there is no distance. @param array<string, mixed> $product also a sample */
    public static function line(array $product): string
    {
        $v = $product['vehicle'];

        return collect([
            $v['year'] ? Display::digits((string) $v['year']) : null,
            $v['km'] ? __('site.shop.km', ['km' => Display::number(number_format($v['km']))]) : ($v['condition'] ? SampleCatalog::t($v['condition']) : null),
        ])->filter()->join(' · ');
    }
}
