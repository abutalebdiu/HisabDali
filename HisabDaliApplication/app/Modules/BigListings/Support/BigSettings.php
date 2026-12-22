<?php

namespace App\Modules\BigListings\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M15.14 The rules of vehicles and big machines, set by the admin at
 * /admin/big_listings/settings and kept as the settings row
 * "big_listings.settings" over the starting values of
 * config('hisabdali.big_listings'). The fee and its days are among the
 * shop's rules (ShopRules, /admin/settings/shop). Added by hand (batch 17).
 */
final class BigSettings
{
    public const KEY = 'big_listings.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // Days one stays in the shop while there is no fee (0 = without end); the seller hears so many days before the end.
        'free_days' => 0,
        'end_notice_days' => 3,
        // The seller's number: only for people with an account (1 or 0), and how many numbers one of them may see in a day.
        'call_login' => 1,
        'call_per_day' => 20,
        // Coming to see it: without an account too (1 or 0), how far ahead, how soon at the earliest, how long one visit takes.
        'guest_viewings' => 1,
        'days_ahead' => 30,
        'notice_hours' => 3,
        'slot_minutes' => 60,
        // Open wishes of one person, and hours before the time when both are reminded.
        'max_open' => 5,
        'remind_hours' => 3,
    ];

    /** [least, most]; the switches are boxes on the form. */
    public const RANGES = [
        'free_days' => [0, 365], 'end_notice_days' => [1, 30], 'call_per_day' => [1, 200], 'days_ahead' => [1, 90], 'notice_hours' => [0, 72],
        'slot_minutes' => [15, 240], 'max_open' => [1, 20], 'remind_hours' => [1, 48],
    ];

    public const SWITCHES = ['call_login', 'guest_viewings'];

    /** Config only. */
    private const FIXED = [
        'per_page' => 20,
        'year_from' => 1950,
        'note_max' => 500,
        'answer_max' => 300,
        'send_per_minute' => 10,
        // Months after which a visit that is over is deleted, with the person's name and number.
        'keep_months' => 6,
    ];

    private static ?array $current = null;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.big_listings'), self::EDITABLE));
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
        return array_key_exists($key, self::EDITABLE) ? (int) self::all()[$key] : config('hisabdali.big_listings.'.$key, self::FIXED[$key] ?? null);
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

            Audit::record('platform.big_listing.settings.updated', $setting,
                summary: __('big_listings.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
