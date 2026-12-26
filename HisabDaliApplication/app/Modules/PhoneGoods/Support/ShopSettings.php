<?php

namespace App\Modules\PhoneGoods\Support;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

/**
 * M63.01, M63.02 Settings of a phone shop for numbers and warranties: kept as
 * businesses.settings "phone_goods" over the starting values of
 * config('hisabdali.phone_goods'), and limits that are config only. Added by
 * hand (batch 38).
 */
final class ShopSettings
{
    /** What the shop may change itself. */
    public const EDITABLE = [
        // 1: who sells at the page has to give the IMEI or serial of what has one.
        'ask_number' => 1,
        // Days at a service centre after which the page calls it late, and the notice counts it.
        'center_days' => 15,
    ];

    public const RANGE = ['ask_number' => [0, 1], 'center_days' => [1, 180]];

    private const FIXED = [
        'news_time' => '09:40',
        'per_page' => 50,
        // Numbers written at one press, and the most of one good offered in a list to pick from.
        'numbers_at_once' => 200,
        'list_most' => 300,
        'warranty_months_max' => 240,
        'replace_days_max' => 365,
    ];

    /** @return array{ask_number: int, center_days: int} */
    public static function of(Business $business): array
    {
        $saved = is_array($business->settings) ? (array) ($business->settings['phone_goods'] ?? []) : [];

        return array_map(intval(...), array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.phone_goods'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.phone_goods.'.$key) ?? self::FIXED[$key] ?? self::EDITABLE[$key];
    }

    /** @param array<string, int|string> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['phone_goods'] = array_map(intval(...), array_intersect_key($values, self::EDITABLE)) + (array) ($settings['phone_goods'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }
}
