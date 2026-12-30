<?php

namespace App\Modules\DairyCows\Support;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

/**
 * M58 Settings of a dairy farm: kept as businesses.settings "dairy" over the
 * starting values of config('hisabdali.dairy'), and limits that are config
 * only. Added by hand (batch 35).
 */
final class DairySettings
{
    /** What the farm may change itself. */
    public const EDITABLE = [
        // A calf is called a heifer (or a bull) from so many months; only a word on the page.
        'heifer_months' => 12,
        // "Less today": so many percent below her own last seven days.
        'drop_pct' => 25,
        // Tell in the app in the evening when a milking was not written.
        'notice' => 1,
        // And when a round to customers was not written (batch 51).
        'round_notice' => 1,
    ];

    /** Least and most of the above. */
    public const RANGE = ['heifer_months' => [6, 36], 'drop_pct' => [5, 80], 'notice' => [0, 1], 'round_notice' => [0, 1]];

    private const FIXED = [
        // Animals of these kinds are the cows, heifers, calves and bulls of the pages.
        'kinds' => ['cow', 'buffalo'],
        'photos' => 6,
        // Litres one cow may give at one time; above it is a slip of the finger.
        'litre_max' => 60,
        // Milk of the whole farm that a field of the day may hold.
        'day_max' => 20000,
        // Days back that a milking may still be written.
        'back_days' => 60,
        // Days her own average is made of, and how many of them must be written.
        'own_days' => 7,
        'own_least' => 3,
        'curve_days' => 60,
        'news_time' => '21:00',
        'round_news_time' => '21:30',
        // Lists stop here.
        'cows_max' => 500,
    ];

    /** @return array{heifer_months: int, drop_pct: int, notice: int, round_notice: int} */
    public static function of(Business $business): array
    {
        $saved = is_array($business->settings) ? (array) ($business->settings['dairy'] ?? []) : [];

        return array_map(intval(...), array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.dairy'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.dairy.'.$key) ?? data_get(self::FIXED, $key) ?? data_get(self::EDITABLE, $key);
    }

    /** @param array<string, int> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['dairy'] = array_map(intval(...), array_intersect_key($values, self::EDITABLE)) + (array) ($settings['dairy'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }
}
