<?php

namespace App\Modules\PriceLists\Support;

use Carbon\Carbon;

/**
 * Settings of M12.06 Price lists, from config('hisabdali.price_lists.*'),
 * with the defaults below used until that block is added to
 * config/hisabdali.php (wiring A.md). Code reads these settings only
 * through here. Added by hand (batch 9).
 */
final class PriceListSettings
{
    public const DEFAULTS = [
        // The four kinds of price list (plan M12.06).
        'kinds' => ['retail', 'wholesale', 'dealer', 'special'],
        // When a customer is on more than one list valid that day, the first
        // kind here wins (most specific first) [default to confirm].
        'party_kind_order' => ['special', 'dealer', 'wholesale', 'retail'],
        // With no list given and no list of the customer's own, the default
        // list of the asked kind is used; when that kind has no rate for the
        // item, fall back to the default retail list [default to confirm].
        'fallback_to_retail' => true,
        // The kind used when nobody says which (sale form, contract 2).
        'default_kind' => 'retail',
        // Field limits.
        'name' => [2, 80],
        'notes_max' => 500,
        // Lines on one list, and empty rows the line editor starts with.
        'max_lines' => 2000,
        'empty_rows' => 5,
        // Lists per page.
        'per_page' => 25,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.price_lists.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return array_values((array) self::get('kinds'));
    }

    /** Today in Asia/Dhaka, YYYY-MM-DD. */
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
