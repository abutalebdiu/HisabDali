<?php

namespace App\Modules\Storefront\Support;

/**
 * Settings of the shop's pages (M16.01) from config('hisabdali.storefront.*'),
 * with the defaults below when a key is missing. Delivery charges and sale
 * areas are the admin's shop rules (App\Modules\Settings\ShopRules). Added
 * by hand (batch 12).
 */
final class StorefrontSettings
{
    public const DEFAULTS = [
        // The sample products of the website's first pages; null: shown everywhere but in production.
        'sample_products' => null,
        // Products on one page of a list (sample products come after the real ones).
        'per_page' => 48,
        // How many the front page shows of each block, and how many category rows it has.
        'home_new' => 8,
        'home_popular' => 8,
        'home_deals' => 4,
        'home_rows' => 4,
        'home_row_products' => 4,
        'home_sellers' => 6,
        'home_vehicles' => 4,
        'related' => 4,
        // Seconds the counts beside the categories and the sellers' districts are kept.
        'counts_cache_seconds' => 60,
        // M16.02: how many words of one search are looked at.
        'search_words' => 8,
        // M16.03: "only 5 kg left" when this many units of the row or fewer can be bought; 0 = never said.
        'few_left' => 10,
        // Banner pictures: how big a file may be, and the longest side kept, pixels.
        'banner_max_kb' => 4096,
        'banner_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'banner_max_side' => 8000,
        'banner_side' => 1600,
        'home_banners' => 5,
        'banners_per_page' => 20,
        // Pictures one visitor may ask for in a minute (a list page has many).
        'picture_rate_per_minute' => 600,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.storefront.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** Whether the sample products stand beside the real ones. */
    public static function samples(): bool
    {
        $on = config('hisabdali.storefront.sample_products');

        // An empty value in .env means "not decided", like a missing one.
        return $on === null || $on === '' ? ! app()->isProduction() : filter_var($on, FILTER_VALIDATE_BOOLEAN);
    }
}
