<?php

namespace App\Support\Settings;

use App\Models\Setting;
use Throwable;

/**
 * Shop delivery and listing rules the HisabDali admin sets at
 * /admin/settings/shop (M19.08 charges, M19.09 rule settings, M15.13 sale
 * areas, M15.14 vehicle listing fee). Every value has a default, so the
 * shop works before the admin saves anything; the owner's starting values
 * are 50 / 100 / 150 taka.
 */
class ShopRules
{
    public const KEY = 'shop.rules';

    /** Charge tiers from narrowest to widest. "upazila" is used only when switched on. */
    public const TIERS = ['upazila', 'district', 'division', 'country'];

    /** Listing sale areas from narrowest to widest (M15.13). */
    public const SCOPES = ['pickup', 'district', 'division', 'country'];

    /** Ways to count the charge for one seller's part of an order. */
    public const BASES = ['order', 'item'];

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'charges' => ['upazila' => 30, 'district' => 50, 'division' => 100, 'country' => 150],
            'upazila_enabled' => false,
            'basis' => 'order',
            'free_enabled' => false,
            'free_min' => 1000,
            'seller_may_narrow' => true,
            'category_scope' => [
                'vegetables' => 'district', 'fish-meat' => 'district', 'dairy-eggs' => 'district',
                'snacks' => 'division', 'vehicles' => 'pickup',
            ],
            'vehicle_fee_enabled' => false,
            'vehicle_fee' => 500,
            'vehicle_days' => 30,
        ];
    }

    /** Saved rules over the defaults. A missing table or row gives the defaults. */
    public static function all(): array
    {
        if (self::$current !== null) {
            return self::$current;
        }

        $saved = [];
        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No database or no settings table yet: use the defaults.
        }

        return self::$current = self::merge($saved);
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    /** Store the admin's rules and use them from now on. */
    public static function save(array $rules): void
    {
        $rules = self::merge($rules);
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $rules]);
        self::$current = $rules;
    }

    /** Use these rules without the database (tests, screenshots). Null goes back to the database. */
    public static function fake(?array $rules = []): void
    {
        self::$current = $rules === null ? null : self::merge($rules);
    }

    /** Tiers in use, narrowest first, with their charge in taka. */
    public static function charges(): array
    {
        $charges = self::get('charges');
        if (! self::get('upazila_enabled')) {
            unset($charges['upazila']);
        }

        return array_intersect_key($charges, array_flip(self::TIERS));
    }

    public static function charge(string $tier): int
    {
        return (int) (self::get('charges')[$tier] ?? 0);
    }

    /** Widest sale area for a category; categories the admin left alone sell across the country. */
    public static function categoryScope(string $category): string
    {
        return self::get('category_scope')[$category] ?? 'country';
    }

    /** Free-delivery amount, or null when free delivery is off. */
    public static function freeFrom(): ?int
    {
        return self::get('free_enabled') ? (int) self::get('free_min') : null;
    }

    /** Vehicle listing fee, or null when listing a vehicle is free. */
    public static function vehicleFee(): ?int
    {
        return self::get('vehicle_fee_enabled') ? (int) self::get('vehicle_fee') : null;
    }

    private static function merge(array $saved): array
    {
        $defaults = self::defaults();
        $rules = array_replace($defaults, array_intersect_key($saved, $defaults));
        $rules['charges'] = array_replace($defaults['charges'], (array) ($saved['charges'] ?? []));
        $rules['category_scope'] = array_replace($defaults['category_scope'], (array) ($saved['category_scope'] ?? []));

        return $rules;
    }
}
