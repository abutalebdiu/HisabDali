<?php

namespace App\Modules\Wishlists\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M16.04 The limits of saved products, set by the admin at /admin/wishlists
 * and kept as the settings row "wishlists.settings" over the starting values
 * of config('hisabdali.wishlists'). Added by hand (batch 17).
 */
final class WishlistSettings
{
    public const KEY = 'wishlists.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // Products one person can keep.
        'max' => 100,
        // Percent a price must fall before its people are told; tell_news 0 = nobody is told anything.
        'drop_percent' => 5,
        'tell_news' => 1,
    ];

    public const RANGES = ['max' => [1, 500], 'drop_percent' => [1, 90], 'tell_news' => [0, 1]];

    /** Config only: how many products the admin's list shows, and the hours between two notes about one product. */
    private const FIXED = ['top' => 20, 'quiet_hours' => 24, 'send_per_minute' => 60];

    private static ?array $current = null;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.wishlists'), self::EDITABLE));
    }

    /** @return array<string, int> */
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

    public static function get(string $key): int
    {
        return (int) (array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.wishlists.'.$key, self::FIXED[$key] ?? 0));
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** @param array<string, int> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = [];

            foreach ($new as $key => $value) {
                if ((int) $old[$key] !== (int) $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.wishlist.settings.updated', $setting,
                summary: __('wishlist.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
