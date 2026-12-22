<?php

namespace App\Modules\LaunchReview\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M26.05 How long a passed review counts and how many days a finding may take: the admin's, kept as the settings row "launch_review.settings" over the starting values here. Added by hand (batch 18). */
final class LaunchSettings
{
    public const KEY = 'launch_review.settings';

    public const EDITABLE = [
        'valid_days' => 180,
        // Days a finding may take, by how bad it is.
        'due_critical' => 1,
        'due_high' => 7,
        'due_medium' => 30,
        'due_low' => 90,
    ];

    public const RANGES = ['valid_days' => [30, 366], 'due_critical' => [0, 7], 'due_high' => [1, 30], 'due_medium' => [1, 120], 'due_low' => [1, 366]];

    /** Config only (config hisabdali.launch_review.*). */
    private const FIXED = [
        // What the server saw may be so old when somebody signs.
        'fresh_hours' => 24,
        'remind_days' => [14, 3, 1],
        'job_time' => '08:20',
        'min_supers' => 2,
        // A talk reported to HisabDali may wait so many hours.
        'report_hours' => 48,
        'per_page' => 25,
        // Passwords of the sample accounts; no real account may have one of them.
        'known_passwords' => ['hisab1234', 'password', '12345678'],
    ];

    /** @return array<string, int> */
    public static function all(): array
    {
        $saved = [];

        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No settings table yet.
        }

        return array_map(intval(...), array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.launch_review'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.launch_review.'.$key) ?? self::FIXED[$key] ?? null;
    }

    /** @param array<string, int> $values */
    public static function save(array $values, string $reason): void
    {
        DB::transaction(function () use ($values, $reason) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            $changes = [];

            foreach ($new as $key => $value) {
                if ($old[$key] !== $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.launch_review.settings', $setting, summary: __('launch_review.audit.settings', [], 'bn'), changes: $changes, meta: ['reason' => $reason], business: false);
        });
    }
}
