<?php

namespace App\Modules\Weather\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M28.01 What the admin sets for the weather at /admin/weather, kept as the
 * settings row "weather.settings" over the starting values below. The limits
 * of work (WorkAdvice) and of dangers (WeatherRules) are proposals until
 * somebody who knows the fields of this country looked at them.
 * The key of the service is not here but in weather_services.
 * Added by hand (batch 25).
 */
final class WeatherSettings
{
    public const KEY = 'weather.settings';

    /** The switch and the chosen service: changed through Services only. */
    public const CHOICE = ['on' => 0, 'service' => 'open_meteo'];

    /** Starting values of the numbers the admin changes. */
    public const EDITABLE = [
        // Hours between two questions about a place, calls a day at most, days shown (today with them).
        'every_hours' => 6,
        'calls_a_day' => 900,
        'days' => 8,
        // After so many failures in a row nothing is asked for so many minutes.
        'pause_after' => 5,
        'pause_minutes' => 60,
        // Months that what was told stays.
        'keep_months' => 13,
        // Work: chance of rain in percent that asks for care and that says no; so many mm are rain; so many wash away.
        'rain_care' => 30,
        'rain_no' => 60,
        'rain_mm' => 5,
        'wash_mm' => 20,
        // Wind (km/h, the strongest of the day) for spraying; damp air (percent) for drying.
        'wind_care' => 16,
        'wind_no' => 25,
        'humidity_care' => 85,
        // Dangers: rain in mm a day, wind in km/h, the coldest and the hottest of a day in °C.
        'heavy_mm' => 44,
        'storm_wind' => 60,
        'cold' => 10,
        'heat' => 38,
    ];

    /** Least and most of each. */
    public const RANGES = [
        'every_hours' => [1, 24], 'calls_a_day' => [1, 100000], 'days' => [3, 14], 'pause_after' => [1, 50], 'pause_minutes' => [5, 1440], 'keep_months' => [1, 60],
        'rain_care' => [1, 100], 'rain_no' => [1, 100], 'rain_mm' => [1, 100], 'wash_mm' => [1, 300], 'wind_care' => [1, 100], 'wind_no' => [1, 150], 'humidity_care' => [30, 100],
        'heavy_mm' => [5, 500], 'storm_wind' => [20, 200], 'cold' => [0, 25], 'heat' => [25, 50],
    ];

    /** How they stand on the page. */
    public const GROUPS = [
        'asking' => ['every_hours', 'calls_a_day', 'days', 'pause_after', 'pause_minutes', 'keep_months'],
        'work' => ['rain_care', 'rain_no', 'rain_mm', 'wash_mm', 'wind_care', 'wind_no', 'humidity_care'],
        'danger' => ['heavy_mm', 'storm_wind', 'cold', 'heat'],
    ];

    /** Config only. */
    private const FIXED = [
        // Seconds to wait for the service; it is asked by a job, never by a page.
        'timeout' => 8,
        'connect_timeout' => 5,
        // Places asked for in one run of a minute, and seconds a run may take.
        'per_run' => 40,
        'run_seconds' => 45,
        // Minutes until a place that failed is tried again; hours that a page's wish stands.
        'retry_minutes' => 10,
        'wanted_hours' => 1,
        // A business counts as in use when somebody of it signed in or its phone was seen in so many days.
        'active_days' => 30,
        // Older than so many times every_hours is "old".
        'stale_times' => 2,
        // Days that every forecast stays as told; later only the last two that were told about each day.
        'keep_all_days' => 30,
        'purge_time' => '03:20',
        'tabs' => 8,
        'urls' => ['open_meteo' => 'https://customer-api.open-meteo.com/v1/forecast', 'openweather' => 'https://api.openweathermap.org/data/3.0/onecall'],
    ];

    /** @var array<string, int|string>|null */
    private static ?array $current = null;

    /** @return array<string, int|string> */
    public static function defaults(): array
    {
        return self::CHOICE + self::EDITABLE;
    }

    /** @return array<string, int|string> */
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

        return self::$current = array_replace(self::defaults(), array_intersect_key($saved, self::defaults()));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::defaults()) ? self::all()[$key] : config('hisabdali.weather.'.$key, self::FIXED[$key] ?? null);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::defaults()));
    }

    /** @param array<string, int|string> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            // As it is in the database now, not as this process read it earlier.
            $setting = Setting::query()->lockForUpdate()->find(self::KEY);
            $old = array_replace(self::defaults(), array_intersect_key((array) ($setting?->value ?? []), self::defaults()));
            $new = array_replace($old, array_intersect_key($values, self::defaults()));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = [];

            foreach ($new as $key => $value) {
                if ((string) $old[$key] !== (string) $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            $changes === [] || Audit::record('platform.weather.settings.updated', $setting,
                summary: __('weather_admin.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
