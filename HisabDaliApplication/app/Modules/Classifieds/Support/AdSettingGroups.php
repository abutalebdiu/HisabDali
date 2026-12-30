<?php

namespace App\Modules\Classifieds\Support;

/** M80.14 The settings of ads in the groups the admin sees at /admin/settings/ads: each is its own form, and can go back to its starting values. Added by hand (batch 20). */
final class AdSettingGroups
{
    /** @var array<string, list<string>> group => keys, in the order of the page */
    public const ALL = [
        'taking' => ['open', 'max_drafts', 'draft_days', 'banned_words', 'check_words', 'rules_bn', 'rules_en'],
        'looking' => ['review_hours', 'auto_on', 'auto_after', 'auto_clean_days', 'same_days', 'price_low', 'price_high', 'market_on', 'market_least', 'market_days'],
        'reports' => ['report_hide', 'report_hours', 'reports_per_day', 'low_hours', 'low_days', 'hide_days', 'ban_days', 'ladder_months'],
        'contact' => ['chat_on', 'offers_on', 'calls_on', 'numbers_per_day', 'chats_per_day', 'chat_months'],
        'days' => ['life_days', 'renew_on', 'renew_days', 'warn_days', 'verified_lift_hours'],
        'free' => ['limits_on', 'limit_days', 'free_mobile', 'free_electronics', 'free_vehicles', 'free_property', 'free_services', 'free_other'],
        'photos' => ['max_photos'],
        'searches' => ['searches_on', 'searches_max', 'search_gap', 'search_hour', 'search_days', 'search_warn'],
        'ratings' => ['ratings_on', 'rating_days', 'rating_edit_days', 'rating_shown_from'],
        'ai' => ['ai_free_on', 'ai_person_month', 'ai_all_day', 'ai_shown'],
        'sms' => ['sms_live', 'sms_fix', 'sms_expiring', 'sms_receipt', 'sms_search', 'search_sms_day', 'sms_daily_max'],
        'sell' => ['extra_on', 'bump_on', 'top_on', 'urgent_on', 'highlight_on', 'spotlight_on', 'spotlight_slots', 'order_days'],
        'packages' => ['packages_on', 'package_warn_days', 'package_lift_from', 'package_lift_to'],
    ];

    /** What HisabDali or a poster pays for: said beside the group. */
    public const COSTS = ['ai', 'sms', 'sell', 'packages'];

    /** @return list<string> the keys of one group; of all of them when there is no such group */
    public static function keys(?string $group): array
    {
        return self::ALL[$group] ?? array_merge(...array_values(self::ALL));
    }

    /** Does any value of the group differ from where it started? */
    public static function isChanged(string $group): bool
    {
        $now = AdSettings::all();
        $start = AdSettings::defaults();

        foreach (self::keys($group) as $key) {
            if ((string) $now[$key] !== (string) $start[$key]) {
                return true;
            }
        }

        return false;
    }

    /** Back to the starting values, only this group. */
    public static function reset(string $group): void
    {
        AdSettings::save(array_intersect_key(AdSettings::defaults(), array_flip(self::keys($group))));
    }
}
