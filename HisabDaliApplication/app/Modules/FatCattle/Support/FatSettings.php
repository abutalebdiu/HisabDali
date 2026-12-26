<?php

namespace App\Modules\FatCattle\Support;

use App\Models\Business;
use Illuminate\Support\Facades\DB;

/**
 * M59 Settings of a fattening farm: kept as businesses.settings "fat_cattle"
 * over the starting values of config('hisabdali.fat_cattle'), and limits that
 * are config only. Added by hand (batch 36).
 */
final class FatSettings
{
    /** What the farm may change itself. */
    public const EDITABLE = [
        // Tell in the app when nobody was weighed for so many days.
        'weigh_notice' => 1,
        'weigh_days' => 30,
    ];

    public const RANGE = ['weigh_notice' => [0, 1], 'weigh_days' => [7, 90]];

    private const FIXED = [
        'kinds' => ['cow', 'buffalo', 'goat', 'sheep'],
        // The sum by tape (sources S1, S2) was made for cattle only.
        'tape_kinds' => ['cow'],
        'inch' => 2.54,
        // Length x girth x girth in inches, divided by this, gives kilos (S2; the same as S1: 300 x 2.2).
        'tape_by' => 660,
        // Animals on one buying form: shown at once, and at most.
        'rows' => 3,
        'rows_max' => 20,
        // Above it is a slip of the finger.
        'kg_max' => 2000,
        'inch_max' => 150,
        // Days back that a weighing may still be written.
        'back_days' => 365,
        'animals_max' => 500,
        'news_time' => '08:00',
        // Points of the little line of an animal.
        'points' => 24,
        // Who grew less: only after so many days between two weighings, among so many of a kind, below so many percent of the others.
        'judge_days' => 14,
        'judge_least' => 3,
        'slow_pct' => 50,
    ];

    /** @return array{weigh_notice: int, weigh_days: int} */
    public static function of(Business $business): array
    {
        $saved = is_array($business->settings) ? (array) ($business->settings['fat_cattle'] ?? []) : [];

        return array_map(intval(...), array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.fat_cattle'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.fat_cattle.'.$key) ?? data_get(self::FIXED, $key) ?? data_get(self::EDITABLE, $key);
    }

    /** @param array<string, int> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['fat_cattle'] = array_map(intval(...), array_intersect_key($values, self::EDITABLE)) + (array) ($settings['fat_cattle'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }
}
