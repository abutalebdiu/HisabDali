<?php

namespace App\Modules\FarmKnowledge\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M27.03 The rules of the store of farming knowledge, set at /admin/farm_knowledge/settings and kept as the
 * settings row "farm_knowledge.settings" over the starting values of config('hisabdali.farm_knowledge').
 * Added by hand (batch 25), like FeaturedSettings.
 */
final class KnowledgeSettings
{
    public const KEY = 'farm_knowledge.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // A published entry is checked again after so many months; the admins hear of it so many days before.
        'check_months' => 12,
        'remind_days' => 30,
        'photos_max' => 6,
        // "Something is wrong here": so many a day from one business.
        'reports_a_day' => 5,
    ];

    /** [least, most]. */
    public const RANGES = ['check_months' => [1, 36], 'remind_days' => [7, 90], 'photos_max' => [1, 12], 'reports_a_day' => [1, 50]];

    /** Config only. */
    private const FIXED = ['per_page' => 20, 'panel_page' => 12, 'photo_side' => 1200, 'photo_small' => 240, 'photo_kb' => 8192, 'treatments_max' => 8, 'sources_max' => 6, 'report_months' => 12, 'job_time' => '07:10'];

    private static ?array $current = null;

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

        return self::$current = array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.farm_knowledge'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.farm_knowledge.'.$key, self::FIXED[$key] ?? null);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::EDITABLE, array_intersect_key($values, self::EDITABLE));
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
                if ($old[$key] !== $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.farm_knowledge.settings.updated', $setting,
                summary: __('farm_knowledge.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
