<?php

namespace App\Modules\FarmCases\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M27.01, M27.04 What the admin sets for questions to an expert and for the
 * pictures of crops at /admin/farm_cases/settings, kept as the settings row
 * "farm_cases.settings" over the starting values of
 * config('hisabdali.farm_cases'). Added by hand (batch 25).
 */
final class CaseSettings
{
    public const KEY = 'farm_cases.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // New questions are taken. Off until somebody holds the role of the farm expert (Cases::taking()).
        'open' => 0,
        // Questions of one business that wait for an expert or for the farmer, and new ones in a month.
        'open_max' => 3,
        'per_month' => 10,
        'answer_hours' => 48,
        // Days after the end the farmer is asked once what came of it.
        'outcome_days' => 14,
        // Days without a word from the farmer after which a question ends by itself.
        'quiet_days' => 30,
        // Months after the end the pictures of a question go.
        'keep_photo_months' => 12,
        // Pictures of crops (M27.01): days they are kept, and how many times a day a business may send some.
        'photo_keep_days' => 180,
        'photo_per_day' => 20,
    ];

    /** Least and most of each. */
    public const RANGES = [
        'open_max' => [1, 50], 'per_month' => [1, 500], 'answer_hours' => [1, 720], 'outcome_days' => [1, 180], 'quiet_days' => [3, 365],
        'keep_photo_months' => [1, 60], 'photo_keep_days' => [7, 1825], 'photo_per_day' => [1, 500],
    ];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'FQ',
        'number_pad' => 6,
        'per_page' => 20,
        // Letters (least, most) of a question, of an answer, of what was tried and what came of it.
        'question' => [10, 1000],
        'answer' => [2, 3000],
        'tried_max' => 500,
        'outcome_max' => 500,
        // Pictures with a question or a message, and in all; how many checked entries one answer may name.
        'photos' => 5,
        'photos_all' => 20,
        'entries' => 5,
        // One look at a plant (M27.01).
        'look_photos' => 3,
        'words_max' => 300,
        'began_max' => 365,
        // One file: how big it may come, which kinds, its longest side, and the longest side and size it is kept with.
        'photo_kb' => 10240,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'photo_max_side' => 6000,
        'photo_side' => 1600,
        'photo_quality' => 82,
        // Which text about pictures and the AI the person agreed to; move it on when lang crop_photos.notice changes.
        'notice_version' => '2026-12-30',
        // Minutes after which an answer of the AI that never came counts as failed.
        'wait_minutes' => 3,
        'job_time' => '03:20',
        'batch' => 200,
    ];

    /** @var array<string, int>|null */
    private static ?array $current = null;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.farm_cases'), self::EDITABLE));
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

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.farm_cases.'.$key, self::FIXED[$key] ?? null);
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

            Audit::record('platform.farm_case.settings.updated', $setting,
                summary: __('farm_cases.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
