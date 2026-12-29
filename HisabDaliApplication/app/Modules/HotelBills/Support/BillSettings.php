<?php

namespace App\Modules\HotelBills\Support;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

/**
 * M69.04 Settings of the bills of a hotel: kept as businesses.settings
 * "hotel_bills" (the rules, and the services made with the first bill), and
 * limits that are config only (config hisabdali.hotel_bills). The rules start
 * empty: nothing is proposed. Added by hand (batch 41).
 */
final class BillSettings
{
    private const OWN = [
        // HotelBills\Support\StayRules.
        'rules' => [],
        // Services in the list of products: kind => item id.
        'items' => [],
    ];

    private const FIXED = [
        // Rows of the rules on calling off.
        'rules_rows' => 6,
        // Goods with a box of their own on the form for a room, rows for the others, rows for services.
        'goods_shown' => 60,
        'goods_rows' => 3,
        'service_rows' => 2,
        'rows_max' => 30,
        // Above it is a slip of the finger: quantity, and a price in taka.
        'qty_max' => 10000,
        'price_max' => 10000000,
        // Goods offered to choose from.
        'goods_max' => 1000,
        // Days back that say what goes to rooms often.
        'often_days' => 60,
        'per_page' => 50,
    ];

    /** @return array{rules: array<string, mixed>, items: array<string, string>} */
    public static function of(Business $business): array
    {
        $saved = is_array($business->settings) ? (array) ($business->settings['hotel_bills'] ?? []) : [];

        return array_replace(self::OWN, array_intersect_key($saved, self::OWN));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.hotel_bills.'.$key) ?? self::FIXED[$key] ?? null;
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['hotel_bills'] = array_intersect_key($values, self::OWN) + (array) ($settings['hotel_bills'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }
}
