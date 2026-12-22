<?php

namespace App\Modules\ShopOffers\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M21.01, M21.02 The rules of offers and coupons, set by the admin at
 * /admin/promotions and kept as the settings row "promotions.settings" over
 * the starting values of config('hisabdali.promotions'). HisabDali's own
 * coupons cost HisabDali money, so they are off at the start. Added by hand
 * (batch 18).
 */
final class PromotionSettings
{
    public const KEY = 'promotions.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // Sellers' offers, sellers' coupons, coupons HisabDali pays for.
        'offers_on' => true,
        'coupons_on' => true,
        'platform_coupons_on' => false,
        // Most percent off with one offer or one coupon.
        'max_percent' => 70,
        // Longest run of an offer or coupon, days.
        'max_days' => 90,
        // Of one shop at a time.
        'max_offers' => 20,
        'max_coupons' => 20,
        // One buyer, one coupon, when the coupon itself says nothing else.
        'uses_per_buyer' => 1,
    ];

    public const RANGES = ['max_percent' => [1, 95], 'max_days' => [1, 366], 'max_offers' => [1, 200], 'max_coupons' => [1, 200], 'uses_per_buyer' => [1, 100]];

    public const SWITCHES = ['offers_on', 'coupons_on', 'platform_coupons_on'];

    /** Config only. */
    private const FIXED = [
        'per_page' => 25,
        'pick_products' => 300,
        // Codes one buyer may hold in the bag, and tries in a minute.
        'codes_in_bag' => 3,
        'tries_per_minute' => 10,
        'code' => [4, 20],
        'home_offers' => 8,
        'batch' => 500,
    ];

    /** @var array<string, mixed>|null */
    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.promotions'), self::EDITABLE));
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
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.promotions.'.$key, self::FIXED[$key] ?? null);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = array_filter(array_map(fn ($key) => $old[$key] === $new[$key] ? null : [$old[$key], $new[$key]], array_combine(array_keys($new), array_keys($new))));

            Audit::record('platform.promotion.settings.updated', $setting,
                summary: __('shop_offer.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);

            if (isset($changes['offers_on'])) {
                DB::afterCommit(fn () => ShopOffers::refreshAll());
            }
        });
    }
}
