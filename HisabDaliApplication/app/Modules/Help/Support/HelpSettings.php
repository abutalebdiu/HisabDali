<?php

namespace App\Modules\Help\Support;

/**
 * M01.07 settings from config('hisabdali.help.*'), with the defaults below
 * used until that block is added to config/hisabdali.php (batch 6 report,
 * CONFIG). The SRS keeps them as platform_settings "help.*", "feedback.*"
 * and "support.*" (Part 5a, "New platform_settings keys"); here they are the
 * three sub-blocks help, feedback and support. The counter help.version is
 * not a setting: it lives in the settings table (HelpVersion).
 *
 *     HelpSettings::get('feedback.max_per_user_day')   // 10
 */
final class HelpSettings
{
    public const DEFAULTS = [
        'help' => [
            // Hosts a video link may point at. Empty: videos off until the product owner names them [PROPOSED].
            'video_hosts' => [],
            // Hosts an https:// link in an article may point at; the platform's own web host (app.url) is always added.
            'link_hosts' => ['hisabdali.com', 'www.hisabdali.com'],
            // Lengths per kind (field table: title 5–120 / 2–40, text 20–10,000 / 10–160).
            'title' => ['article' => [5, 120], 'tour_step' => [2, 40]],
            'body' => ['article' => [20, 10000], 'tour_step' => [10, 160]],
            'video_seconds' => [5, 600],
            'url_max' => 500,
            'sort' => [0, 999],
            'default_sort' => 100,
            'max_app_build' => 999999,
            // Articles per page of GET bundle (edge case: pages of 100).
            'bundle_page_size' => 100,
            // Admin list and panel search.
            'per_page' => 25,
            // Helpful % shows from this many votes (BR-M01.07-06).
            'min_votes_for_share' => 5,
            // The tour the panel lists as "শুরুর পরিচিতি".
            'first_tour' => 'first_run',
            // Anchor keys of the newest app build (BR-M01.07-03). Stand-in until each build publishes its list.
            'anchor_keys' => ['home.quick_entry_fab', 'nav.transactions', 'nav.farm', 'nav.reports', 'app_bar.sync_state', 'sale.payment_section'],
        ],
        'feedback' => [
            // FR-M01.07-09, BR-M01.07-04 [PROPOSED]. Article votes are not counted.
            'max_per_user_day' => 10,
            // The Asia/Dhaka day the limit counts in.
            'day_timezone' => 'Asia/Dhaka',
            'message' => [10, 1000],
            'reply' => [2, 1000],
            'note_max' => 1000,
            // "আমার মতামত" shows the first 60 characters (workflow 5).
            'preview_chars' => 60,
            'per_page' => 25,
            'api_limit' => 25,
            'api_max_limit' => 100,
            // BR-M01.07-05: the only keys diagnostics may hold.
            'diagnostics_keys' => ['app_build', 'os_version', 'device_model', 'locale', 'last_pull_at', 'unsent_count', 'held_count', 'last_error_traces', 'free_storage_mb'],
            'max_error_traces' => 5,
            // PG-D16 summary strip: average rating over this many days.
            'rating_days' => 30,
        ],
        'support' => [
            // BR-M01.07-07: helpline card hidden while empty [ASSUMPTION, OI-132].
            'phone' => null,
            'hours_bn' => null,
            'hours_en' => null,
        ],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.help.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** @return list<string> link hosts plus the platform's own web host */
    public static function linkHosts(): array
    {
        $hosts = array_map('strtolower', (array) self::get('help.link_hosts'));
        $own = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (is_string($own) && $own !== '') {
            $hosts[] = strtolower($own);
        }

        return array_values(array_unique(array_filter($hosts)));
    }

    /** @return list<string> */
    public static function videoHosts(): array
    {
        return array_values(array_filter(array_map('strtolower', (array) self::get('help.video_hosts'))));
    }

    /** Helpline card (BR-M01.07-07): null while support.phone is empty. @return array{phone: string, hours: string}|null */
    public static function helpline(?string $locale = null): ?array
    {
        $phone = trim((string) self::get('support.phone'));

        if ($phone === '') {
            return null;
        }

        $en = ($locale ?? app()->getLocale()) === 'en';
        $hours = trim((string) self::get($en ? 'support.hours_en' : 'support.hours_bn'));

        return ['phone' => $phone, 'hours' => $hours, 'tel' => preg_replace('/[^\d+]/', '', $phone) ?? $phone];
    }
}
