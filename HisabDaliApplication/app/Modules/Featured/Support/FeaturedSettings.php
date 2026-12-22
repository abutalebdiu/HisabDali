<?php

namespace App\Modules\Featured\Support;

use App\Models\Setting;
use App\Modules\Featured\Models\FeaturedListing;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M21.03 The rules of products in front, set by the admin at
 * /admin/featured/settings and kept as the settings row "featured.settings"
 * over the starting values of config('hisabdali.featured').
 *
 * Two switches, both off at the start: "on" shows products in front at all;
 * "sell" lets sellers ask and pay, and needs a price for at least one
 * place. A place without a price is not offered to sellers; the admin can
 * still put a product there for nothing. Added by hand (batch 18).
 */
final class FeaturedSettings
{
    public const KEY = 'featured.settings';

    /** Starting values of what the admin changes. Prices in paisa a day, null = not set. */
    public const EDITABLE = [
        'on' => false,
        'sell' => false,
        'price_home' => null,
        'price_category' => null,
        'price_search' => null,
        // How many are shown at once; when there are more they take turns.
        'slots_home' => 4,
        'slots_category' => 3,
        'slots_search' => 3,
        'days_min' => 3,
        'days_max' => 30,
        // How far ahead the first day may be, and how many one shop may have waiting or running.
        'days_ahead' => 14,
        'max_open' => 10,
        // Categories (ids) whose products are never put in front, besides those that always may not (FeaturedRules).
        'never' => [],
    ];

    /** [least, most] of the numbers. */
    public const RANGES = [
        'slots_home' => [1, 12], 'slots_category' => [1, 9], 'slots_search' => [1, 9],
        'days_min' => [1, 90], 'days_max' => [1, 365], 'days_ahead' => [0, 90], 'max_open' => [1, 100],
    ];

    public const SWITCHES = ['on', 'sell'];

    /** Config only. */
    private const FIXED = [
        'per_page' => 20,
        'press_per_minute' => 60,
        // Words that make a product a pesticide whatever its category says.
        'pesticide_words' => ['কীটনাশক', 'বালাইনাশক', 'আগাছানাশক', 'ছত্রাকনাশক', 'pesticide', 'insecticide', 'herbicide', 'fungicide', 'weed killer', 'weedicide'],
        // Pages opened by these are not counted.
        'bots' => ['bot', 'crawl', 'spider', 'slurp', 'preview', 'facebookexternalhit', 'curl', 'wget', 'python', 'headless'],
        // The figures of a day are kept so many months.
        'keep_months' => 24,
    ];

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.featured'), self::EDITABLE));
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$current !== null) {
            return self::$current;
        }

        $saved = [];
        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No settings table yet: the starting values.
        }

        return self::$current = array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.featured.'.$key, self::FIXED[$key] ?? null);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** Paisa a day of a place, or null when it has no price. */
    public static function price(string $place): ?int
    {
        $paisa = self::get('price_'.$place);

        return $paisa === null || (int) $paisa < 1 ? null : (int) $paisa;
    }

    /** What sellers may ask for now. @return array<string, int> place => paisa a day */
    public static function offered(): array
    {
        if (! self::get('on') || ! self::get('sell')) {
            return [];
        }

        return array_filter(array_combine(FeaturedListing::PLACES, array_map(self::price(...), FeaturedListing::PLACES)));
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = [];

            foreach ($new as $key => $value) {
                if ($old[$key] != $value || ($old[$key] === null) !== ($value === null)) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.featured.settings.updated', $setting,
                summary: __('featured.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
