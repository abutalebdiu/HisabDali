<?php

namespace App\Modules\Listings\Support;

use App\Modules\Settings\ShopRules;

/**
 * Settings of the online listings (M15.04, M15.05, M15.09 to M15.13) from
 * config('hisabdali.listings.*'), with the defaults below when a key is
 * missing. How many first listings of a seller the admin looks at is the
 * admin's own setting (/admin/settings/shop). Added by hand (batch 12).
 */
final class ListingSettings
{
    public const DEFAULTS = [
        'per_page' => 20,
        'max_variants' => 30,
        'max_tiers' => 5,
        'max_specs' => 20,
        'spec_label_max' => 60,
        'spec_value_max' => 200,
        // Photos: how many, how big, and the longest side kept, pixels.
        'min_photos' => 1,
        'max_photos' => 10,
        'photo_max_kb' => 5120,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'photo_max_side' => 8000,
        'photo_side' => 1200,
        'thumb_side' => 400,
        // Before it goes live: a description of at least this many characters.
        'min_description' => 10,
        // The area a new listing starts with, by category slug (Plan M15.13); any other category: the whole country.
        'start_scope' => [
            'vegetables' => 'district', 'fruits' => 'district', 'fish-meat' => 'district', 'dairy-eggs' => 'district', 'snacks' => 'division',
        ],
        'review_reason' => [5, 500],
        // Minutes the list of sellers that may sell is kept.
        'sellers_cache_seconds' => 60,
        // Bulk pages (M15.10).
        'bulk_max' => 200,
        'web_rate_per_minute' => 120,
        'refresh_time' => '00:20',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.listings.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** The first this many listings of a new seller wait for the admin (Plan M15.12). */
    public static function reviewFirst(): int
    {
        return (int) (ShopRules::get('review_first') ?? 5);
    }

    /** @return array{0: int, 1: int} */
    public static function reason(): array
    {
        $value = array_values((array) self::get('review_reason'));

        return [(int) ($value[0] ?? 5), (int) ($value[1] ?? 500)];
    }
}
