<?php

namespace App\Modules\IdentityChecks\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M80.13 What the admin sets for the verified mark at
 * /admin/identity_checks/settings, kept as the settings row
 * "identity_checks.settings" over the starting values of
 * config('hisabdali.identity_checks'). How much higher the ads of a
 * verified person stand is with the other rules of ads
 * (AdSettings, verified_lift_hours). Added by hand (batch 22).
 */
final class IdentitySettings
{
    public const KEY = 'identity_checks.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // New ones are taken in; those who have the mark keep it.
        'open' => 1,
        // So many tries of one person in 30 days.
        'tries' => 3,
        // Hours until the person should have an answer.
        'answer_hours' => 48,
        // Days the pictures stay after a yes, and everything after a no or the end of a mark.
        'keep_verified_days' => 30,
        'keep_refused_days' => 7,
    ];

    /** Least and most of each. */
    public const RANGES = ['open' => [0, 1], 'tries' => [1, 20], 'answer_hours' => [1, 720], 'keep_verified_days' => [1, 365], 'keep_refused_days' => [1, 90]];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'IC',
        'number_pad' => 6,
        'per_page' => 25,
        'min_age' => 18,
        'try_days' => 30,
        'nid_lengths' => [10, 13, 17],
        // One file: how big, which kinds, the longest side at least (smaller cannot be read) and at most kept.
        'photo_kb' => 6144,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'photo_least' => 500,
        'photo_side' => 1600,
        'send_per_minute' => 10,
        // Which text the person agreed to; move it on when the words of lang identity_checks.agree change.
        'rules_version' => '2026-12-27',
        'job_time' => '03:50',
        'batch' => 500,
    ];

    /** @var array<string, int>|null */
    private static ?array $current = null;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.identity_checks'), self::EDITABLE));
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
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.identity_checks.'.$key, self::FIXED[$key] ?? null);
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

            Audit::record('platform.identity_check.settings.updated', $setting,
                summary: __('identity_checks.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
