<?php

namespace App\Modules\Classifieds\Support;

use App\Models\Setting;
use App\Modules\Sellers\Support\WordMatch;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M80.02, M80.03 (and the start of M80.10, M80.14) The rules of personal ads,
 * set by the admin at /admin/ads/settings and kept as the settings row
 * "ads.settings" over the starting values of config('hisabdali.ads'). Every
 * fee of ads comes with M80.10 and M80.11; nothing here costs money. When the
 * words of the ad rules change, their version and date move on by themselves.
 * Added by hand (batch 19).
 */
final class AdSettings
{
    public const KEY = 'ads.settings';

    /** What the free ads are counted by (Plan 07 §8). */
    public const GROUPS = ['mobile', 'electronics', 'vehicles', 'property', 'services', 'other'];

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // New ads are taken in; the free places are counted (1 or 0).
        'open' => 1,
        'limits_on' => 1,
        // Free ads of one person in so many days, for each group.
        'limit_days' => 30,
        'free_mobile' => 2,
        'free_electronics' => 3,
        'free_vehicles' => 1,
        'free_property' => 2,
        'free_services' => 3,
        'free_other' => 5,
        // Days an ad will stay live once it is approved.
        'life_days' => 60,
        // Pictures of one ad; drafts one person may keep, and days after which an untouched one is deleted.
        'max_photos' => 10,
        'max_drafts' => 10,
        'draft_days' => 60,
        // Words no ad may hold (Plan 07 §9), with commas; the list of the shop (M24.05) counts as well.
        'banned_words' => '',
        // Words an admin should look at first: things and work that need a licence.
        'check_words' => '',
        // The rules a poster agrees to; empty = the starting words of the language files.
        'rules_bn' => '',
        'rules_en' => '',
        'rules_version' => 1,
        'rules_on' => '2026-12-22',
    ];

    /** [least, most] of the numbers on the form. */
    public const RANGES = [
        'limit_days' => [1, 365], 'free_mobile' => [0, 1000], 'free_electronics' => [0, 1000], 'free_vehicles' => [0, 1000], 'free_property' => [0, 1000], 'free_services' => [0, 1000], 'free_other' => [0, 1000],
        'life_days' => [1, 365], 'max_photos' => [1, 20], 'max_drafts' => [1, 50], 'draft_days' => [7, 365],
    ];

    public const SWITCHES = ['open', 'limits_on'];

    public const WORDS = ['banned_words', 'check_words', 'rules_bn', 'rules_en'];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'AD',
        'number_pad' => 6,
        'per_page' => 25,
        'mine_per_page' => 20,
        // Letters of a title and a description (least, most); the dearest price in whole taka.
        'title' => [10, 70],
        'description' => [20, 4000],
        'max_price' => 999999999,
        'reason' => [5, 500],
        // One file: how big, how many pixels at most; the longest side kept, and of the small picture; quality.
        'photo_kb' => 5120,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'photo_pixels' => 40000000,
        'photo_side' => 1600,
        'thumb_side' => 480,
        'photo_quality' => 82,
        // Warnings: longest side below it is small; sharpness below it is blurred; a side ratio from it on looks like a phone's screen.
        'small_side' => 600,
        'sharp_least' => 12,
        'screen_ratio' => 1.9,
        // How many of the 64 bits of two looks may differ and still be the same picture.
        'look_distance' => 5,
        'year_from' => 1950,
        'send_per_minute' => 30,
        'job_time' => '03:40',
        'batch' => 500,
    ];

    private static ?array $current = null;

    /** @return array<string, int|string> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_filter(array_intersect_key((array) config('hisabdali.ads'), self::EDITABLE), fn ($v) => $v !== null));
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

        return self::$current = array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.ads.'.$key, self::FIXED[$key] ?? null);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** @param array<string, int|string> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_diff_key(array_intersect_key($values, self::EDITABLE), ['rules_version' => 1, 'rules_on' => 1]));

            if (trim((string) $new['rules_bn']) !== trim((string) $old['rules_bn']) || trim((string) $new['rules_en']) !== trim((string) $old['rules_en'])) {
                $new['rules_version'] = (int) $old['rules_version'] + 1;
                $new['rules_on'] = Carbon::now('Asia/Dhaka')->toDateString();
            }

            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = [];

            foreach ($new as $key => $value) {
                if ((string) $old[$key] !== (string) $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.ad.settings.updated', $setting,
                summary: __('classifieds.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }

    /** Free ads of one person in this group, or null while they are not counted. */
    public static function free(string $group): ?int
    {
        return self::get('limits_on') ? (int) self::get('free_'.(in_array($group, self::GROUPS, true) ? $group : 'other')) : null;
    }

    /** The admin's own words; those of the shop's list (M24.05) come on top. @return list<string> */
    public static function bannedWords(): array
    {
        return WordMatch::split((string) self::get('banned_words'));
    }

    /** @return list<string> */
    public static function checkWords(): array
    {
        return WordMatch::split((string) self::get('check_words'));
    }

    /** The rules a poster agrees to, line by line. @return list<string> */
    public static function rules(?string $locale = null): array
    {
        $locale ??= app()->getLocale() === 'en' ? 'en' : 'bn';
        $own = trim((string) self::get('rules_'.$locale));

        return $own === ''
            ? array_values((array) __('classifieds.rules.start', [], $locale))
            : array_values(array_filter(array_map(trim(...), preg_split('/\R/u', $own) ?: []), fn (string $l) => $l !== ''));
    }

    public static function rulesOn(): Carbon
    {
        return Carbon::parse((string) self::get('rules_on'), 'Asia/Dhaka');
    }
}
