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
 * M80.02 to M80.11, M80.14 The rules of personal ads, set by the admin at
 * /admin/settings/ads and kept as the settings row
 * "ads.settings" over the starting values of config('hisabdali.ads'). What
 * costs a poster money (SELLING) and what costs HisabDali money (sms_*) starts
 * off; the prices themselves stand in ad_prices (App\Modules\AdBoosts). When the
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

        // ---- M80.07 looking at ads (batch 20): the promise in hours; ads of known people live at once where the category says so.
        'review_hours' => 2,
        'auto_on' => 0,
        // Known: so many approved ads, and nothing refused or punished for so many days.
        'auto_after' => 3,
        'auto_clean_days' => 90,
        // The same title or picture of one person within so many days is marked as the same ad again.
        'same_days' => 30,
        // A price below or above so many percent of the middle price of its kind is marked.
        'price_low' => 30,
        'price_high' => 300,

        // ---- M80.08 reports and the ladder for giving the same ad again and again.
        'report_hide' => 3,
        'report_hours' => 4,
        'reports_per_day' => 10,
        'low_hours' => 24,
        'low_days' => 7,
        'hide_days' => 7,
        'ban_days' => 365,
        // A step is forgotten after so many months.
        'ladder_months' => 12,

        // ---- M80.04 the range of prices beside an ad: from so many ads of the last so many days.
        'market_on' => 1,
        'market_least' => 5,
        'market_days' => 180,

        // ---- M80.05, M80.06 getting in touch: of one person in a day.
        'chat_on' => 1,
        'offers_on' => 1,
        'calls_on' => 1,
        'numbers_per_day' => 20,
        'chats_per_day' => 20,
        // Messages are deleted so many months after the last one.
        'chat_months' => 12,

        // ---- M80.09 renewing for nothing, and the warning before the last day.
        'renew_on' => 1,
        'renew_days' => 7,
        'warn_days' => 3,
        // ---- M80.13 (batch 22): in "newest first" an ad of a verified person counts as so many hours newer; 0 = no difference.
        'verified_lift_hours' => 12,
        // SMS to the poster, paid by HisabDali: all off at the start.
        'sms_live' => 0,
        'sms_fix' => 0,
        'sms_expiring' => 0,
        'sms_receipt' => 0,
        'sms_daily_max' => 200,

        // ---- M80.10, M80.11 what a poster can buy: all off, and none can be on without a price.
        'extra_on' => 0,
        'bump_on' => 0,
        'top_on' => 0,
        'urgent_on' => 0,
        'highlight_on' => 0,
        'spotlight_on' => 0,
        'spotlight_slots' => 6,
        // An unpaid order is called off after so many days.
        'order_days' => 3,

        // ---- M80.12 packages for shops and dealers (batch 22): off, and not on without an active package; the reminder before
        // the end; between which hours (Dhaka) their ads go up by themselves.
        'packages_on' => 0,
        'package_warn_days' => 7,
        'package_lift_from' => 8,
        'package_lift_to' => 22,

        // ---- M80.15 (batch 24) kept searches: how many of one person; news of "at once" at most once in so many minutes, of "daily" at
        // this hour (Dhaka); one nobody opens ends after so many days, told so many days before. The SMS is paid by HisabDali: off.
        'searches_on' => 1,
        'searches_max' => 10,
        'search_gap' => 30,
        'search_hour' => 9,
        'search_days' => 90,
        'search_warn' => 7,
        'sms_search' => 0,
        'search_sms_day' => 1,
        // Opinions about who posts ads: so many days after the two dealt with each other, changed within so many; the average from so many on.
        'ratings_on' => 1,
        'rating_days' => 60,
        'rating_edit_days' => 7,
        'rating_shown_from' => 3,

        // ---- M80.17 (batch 48) the writing help of the AI for people without a business of their own, paid by HisabDali: off, and not on
        // without both numbers (0 = none is typed yet). Whether buyers read that words are the AI's: off; admins and the poster always do.
        'ai_free_on' => 0,
        'ai_person_month' => 0,
        'ai_all_day' => 0,
        'ai_shown' => 0,
    ];

    /** What can be bought: the switch is <key>_on, the price in ad_prices. */
    public const SELLING = ['extra', 'bump', 'top', 'urgent', 'highlight', 'spotlight'];

    /** [least, most] of the numbers on the form. */
    public const RANGES = [
        'limit_days' => [1, 365], 'free_mobile' => [0, 1000], 'free_electronics' => [0, 1000], 'free_vehicles' => [0, 1000], 'free_property' => [0, 1000], 'free_services' => [0, 1000], 'free_other' => [0, 1000],
        'life_days' => [1, 365], 'max_photos' => [1, 20], 'max_drafts' => [1, 50], 'draft_days' => [7, 365],
        'review_hours' => [1, 168], 'auto_after' => [1, 100], 'auto_clean_days' => [1, 730], 'same_days' => [1, 365], 'price_low' => [1, 99], 'price_high' => [101, 10000],
        'report_hide' => [1, 100], 'report_hours' => [1, 168], 'reports_per_day' => [1, 100], 'low_hours' => [1, 720], 'low_days' => [1, 90], 'hide_days' => [1, 365], 'ban_days' => [1, 3650], 'ladder_months' => [1, 60],
        'market_least' => [3, 100], 'market_days' => [7, 730], 'numbers_per_day' => [1, 500], 'chats_per_day' => [1, 500], 'chat_months' => [1, 60],
        'renew_days' => [1, 90], 'warn_days' => [1, 30], 'verified_lift_hours' => [0, 168], 'sms_daily_max' => [0, 100000], 'spotlight_slots' => [1, 24], 'order_days' => [1, 30],
        'package_warn_days' => [2, 30], 'package_lift_from' => [0, 23], 'package_lift_to' => [1, 24],
        'searches_max' => [1, 100], 'search_gap' => [5, 1440], 'search_hour' => [6, 22], 'search_days' => [14, 730], 'search_warn' => [1, 13], 'search_sms_day' => [1, 10],
        'ai_person_month' => [0, 1000], 'ai_all_day' => [0, 100000],
        'rating_days' => [1, 365], 'rating_edit_days' => [0, 60], 'rating_shown_from' => [1, 50],
    ];

    public const SWITCHES = ['open', 'limits_on', 'auto_on', 'market_on', 'chat_on', 'offers_on', 'calls_on', 'renew_on', 'sms_live', 'sms_fix', 'sms_expiring', 'sms_receipt', 'extra_on', 'bump_on', 'top_on', 'urgent_on', 'highlight_on', 'spotlight_on', 'packages_on', 'searches_on', 'sms_search', 'ratings_on', 'ai_free_on', 'ai_shown'];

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
