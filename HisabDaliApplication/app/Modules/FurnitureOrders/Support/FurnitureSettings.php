<?php

namespace App\Modules\FurnitureOrders\Support;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

/** M71.01 Limits of orders for furniture (config hisabdali.furniture_orders), and the service item a business has for their bills (businesses.settings "furniture_orders"). Nothing here has a price or a percent. Added by hand (batch 42). */
final class FurnitureSettings
{
    private const FIXED = [
        'pieces_max' => 30,
        'qty_max' => 5000,
        'photos' => 4,
        'photo_side' => 1600,
        'photo_kb' => 8192,
        // Above it is a slip of the finger, in taka.
        'price_max' => 100000000,
        'per_page' => 30,
        'news_hours' => [7, 11],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.furniture_orders.'.$key) ?? self::FIXED[$key] ?? null;
    }

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        return is_array($business->settings) ? (array) ($business->settings['furniture_orders'] ?? []) : [];
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['furniture_orders'] = $values + (array) ($settings['furniture_orders'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }
}
