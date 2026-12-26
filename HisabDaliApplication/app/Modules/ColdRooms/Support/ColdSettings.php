<?php

namespace App\Modules\ColdRooms\Support;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

/**
 * M61 Settings of a cold storage: kept as businesses.settings "cold_storage"
 * over the starting values of config('hisabdali.cold_storage'), and limits
 * that are config only. Added by hand (batch 37).
 */
final class ColdSettings
{
    /** What the storage may change itself. */
    public const EDITABLE = [
        // 1: sacks go out when their rent is paid; with rent owed only with a tick and a word.
        'rent_first' => 1,
        // Tell in the app so many days before the last day of a season, and on the day after it.
        'notice' => 1,
        'notice_days' => 15,
    ];

    public const RANGE = ['rent_first' => [0, 1], 'notice' => [0, 1], 'notice_days' => [1, 60]];

    private const FIXED = [
        'news_time' => '08:35',
        'per_page' => 50,
        // Above it is a slip of the finger.
        'sacks_max' => 100000,
        'back_days' => 365,
        // Farmers billed at one press of the bill of the season; the rest at the next press.
        'bills_at_once' => 100,
        'rates_max' => 100,
        // The highest rent of a kilo that is in force, as told by the source; empty = no line is shown.
        'rent_ceiling' => [],
    ];

    /** @return array{rent_first: int, notice: int, notice_days: int} */
    public static function of(Business $business): array
    {
        $saved = is_array($business->settings) ? (array) ($business->settings['cold_storage'] ?? []) : [];

        return array_map(intval(...), array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.cold_storage'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.cold_storage.'.$key) ?? data_get(self::FIXED, $key) ?? data_get(self::EDITABLE, $key);
    }

    /** The service "rent of the cold storage" in the list of products, once it was made. */
    public static function itemId(Business $business): ?string
    {
        return is_array($business->settings) ? ($business->settings['cold_storage']['item_id'] ?? null) : null;
    }

    /** @param array<string, int|string> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['cold_storage'] = array_map(intval(...), array_intersect_key($values, self::EDITABLE)) + array_intersect_key($values, ['item_id' => 1]) + (array) ($settings['cold_storage'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }
}
