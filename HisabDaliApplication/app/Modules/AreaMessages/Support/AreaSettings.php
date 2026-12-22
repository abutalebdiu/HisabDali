<?php

namespace App\Modules\AreaMessages\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M22.05 The rules of messages to a place, set at /admin/area_messages/settings
 * and kept as the settings row "area_messages.settings" over the starting
 * values of config('hisabdali.area_messages'). SMS costs HisabDali money, so
 * both of its switches start off: one for important messages, one for news
 * (which go by SMS only to people who agreed to marketing). Added by hand
 * (batch 18).
 */
final class AreaSettings
{
    public const KEY = 'area_messages.settings';

    public const EDITABLE = [
        'sms_important' => false,
        'sms_news' => false,
        // SMS of these messages on one day (Dhaka); the rest wait for the next.
        'sms_per_day' => 500,
        'sms_parts_max' => 3,
        // Months after the end when the list of who got it is deleted; the sums stay.
        'keep_months' => 12,
    ];

    public const RANGES = ['sms_per_day' => [1, 1000000], 'sms_parts_max' => [1, 6], 'keep_months' => [1, 60]];

    public const SWITCHES = ['sms_important', 'sms_news'];

    /** Config only. */
    private const FIXED = [
        'per_page' => 20,
        // People told in one wave (a wave a minute), and SMS in one wave.
        'batch' => 200,
        'sms_batch' => 100,
        'tries' => 3,
        // Taken by a wave that did not finish: minutes before it is looked at again.
        'stuck_minutes' => 10,
        // How far ahead a message can be planned, days.
        'days_ahead' => 60,
    ];

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.area_messages'), self::EDITABLE));
    }

    /** @return array<string, mixed> */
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
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.area_messages.'.$key, self::FIXED[$key] ?? null);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** May messages of this kind go by SMS now? */
    public static function smsOn(string $kind): bool
    {
        return (bool) self::get('sms_'.$kind);
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = [];

            foreach ($new as $key => $value) {
                if ($old[$key] != $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.area_message.settings.updated', $setting,
                summary: __('area_messages.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
