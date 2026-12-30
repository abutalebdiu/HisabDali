<?php

namespace App\Modules\Ai\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Settings of the AI gateway and its limits (M36.01 BR-M36.01-11, M36.07
 * BR-M36.07-07) from config('hisabdali.ai.*'), with the batch-7 defaults
 * below used until that block is added to config/hisabdali.php (see the
 * batch report, CONFIG). Added by hand.
 *
 * The keys in EDITABLE are the STARTING VALUES of what a platform admin
 * changes at /admin/ai/settings; saved values live in the settings row
 * "ai.settings" (App\Models\Setting, like FeeSettings) and win over config.
 *
 * No model name, key or URL of any AI provider is written here or in
 * config: HttpProvider reads HISAB_AI_URL, HISAB_AI_KEY and HISAB_AI_MODEL
 * from the environment only (FR-M36.01-10, FR-M36.01-23). Prices have no
 * default (BR-M36.01-09: they come from the provider contract).
 */
final class AiSettings
{
    public const KEY = 'ai.settings';

    public const DEFAULTS = [
        // ---- Starting values; changed at /admin/ai/settings (EDITABLE).
        // Emergency switch for every AI call (FR-M36.01-20); not the G7/G2 rollout gate.
        'enabled' => true,
        // Per-feature switches (ai.feature.<feature>.enabled).
        'features' => ['entry_draft' => true, 'photo_draft' => true, 'dues_reminder' => true, 'question' => true, 'crop_photo' => false, 'ad_writer' => false, 'ad_reply' => false],
        // M36.07 limits (OI-148 proposals).
        'default_monthly_requests' => 300,
        'max_requests_per_user_day' => 50,
        'max_requests_per_user_minute' => 6,
        'warn_percent' => 80,
        // Platform budget in USD a month; null = not set (refused in production unless the fake provider is used, FR-M36.07-09).
        'platform_monthly_budget_usd' => null,
        'budget_warn_percent' => 80,
        // Cost (BR-M36.01-09): USD per million tokens, from the provider contract; null = not set.
        'price_input_per_million_usd' => null,
        'price_output_per_million_usd' => null,
        // Dollar rate for showing cost in taka; null = not set (MSG-M36.07-12).
        'usd_to_bdt' => null,

        // ---- Config only.
        // Provider adapter key: 'fake' (no network) or 'http' (HISAB_AI_URL / KEY / MODEL from env).
        'provider' => 'fake',
        // Adapter keys that may be used (FR-M36.01-11).
        'approved_providers' => ['fake', 'http'],
        // HttpProvider: everything from the environment. Never write a URL, key or model name here.
        // Pictures go out only with HISAB_AI_PICTURES=true; HISAB_AI_PICTURE_MODEL = another model for them (M36.03).
        'http' => ['url' => null, 'key' => null, 'model' => null, 'pictures' => null, 'picture_model' => null],
        // One call with pictures (M36.03, batch 11): how many, size of each after shrinking, kinds, and its own longer wait.
        'pictures' => ['max' => 3, 'max_kb' => 2048, 'mimes' => ['image/jpeg'], 'timeout_seconds' => 25],
        // Module and consent checks (BR-M36.01-01 checks 2 and 4).
        'module_key' => 'ai.assistant',
        'require_consent' => true,
        // Budget must be set before real use in production (FR-M36.07-09); the fake provider is exempt.
        'budget_required_in_production' => true,
        // Input size (check 5).
        'max_input_chars' => 500,
        // Timeouts and circuit breaker (BR-M36.01-07).
        'llm_timeout_seconds' => 6,
        'circuit' => ['failures' => 5, 'window_seconds' => 120, 'open_seconds' => 300],
        // Replay window of client_request_id, hours (FR-M36.01-03).
        'replay_hours' => 24,
        // Masked input and answer texts are kept this many days, then cleared (Part 1 §5.9 "AI logs").
        'log_text' => true,
        'log_days' => 90,
        // Masking (BR-M36.01-02, BR-M36.01-03; OI-152 word lists).
        'mask' => [
            'account_words' => ['অ্যাকাউন্ট', 'একাউন্ট', 'হিসাব নম্বর', 'হিসাব নং', 'ব্যাংক', 'a/c', 'account'],
            'name_honorifics' => ['মিয়া', 'মিঞা', 'ভাই', 'ভাইয়া', 'সাহেব', 'সাব', 'আপা', 'বুবু', 'চাচা', 'মামা', 'কাকা', 'দাদা', 'দা', 'ভাবী', 'ভাবি', 'বাবু'],
            'name_stopwords' => ['মোঃ', 'মোছাঃ', 'শেখ', 'মিয়া', 'উদ্দিন', 'আলী', 'বেগম', 'খাতুন'],
            'max_candidates' => 5,
            // Names read from the business to mask: parties (active and archived), members and the user.
            'max_names' => 5000,
        ],
        // Prompt versions (ai_prompts).
        'prompt' => ['key_max' => 40, 'body_min' => 20, 'body_max' => 20000, 'notes_max' => 500, 'reason' => [10, 250]],
        // Prompt keys known to the admin page (feature => prompt key).
        'prompt_keys' => ['entry_draft', 'photo_draft', 'dues_reminder', 'question', 'crop_photo', 'ad_writer', 'ad_reply'],
        // Limit overrides (M36.07 BR-M36.07-06).
        'override' => ['max' => 100000, 'months_ahead' => 12, 'reason' => [10, 250]],
        'settings_reason' => [10, 250],
        // Ranges of the editable values (BR-M36.07-07).
        'ranges' => [
            'default_monthly_requests' => [0, 100000],
            'max_requests_per_user_day' => [1, 1000],
            'max_requests_per_user_minute' => [1, 60],
            'warn_percent' => [50, 99],
            'budget_warn_percent' => [50, 99],
            'platform_monthly_budget_usd' => [0, 1000000],
            'price_per_million_usd' => [0, 1000],
            'usd_to_bdt' => [1, 1000],
        ],
        // Remaining turns amber at this percent of the limit or less (BR-M36.07-08).
        'low_percent' => 10,
        // Months shown on the admin usage page.
        'usage_months' => 24,
        'per_page' => 25,
        'timezone' => 'Asia/Dhaka',
    ];

    /** Values a platform admin changes at /admin/ai/settings. */
    public const EDITABLE = [
        'enabled', 'features', 'default_monthly_requests', 'max_requests_per_user_day', 'max_requests_per_user_minute',
        'warn_percent', 'platform_monthly_budget_usd', 'budget_warn_percent',
        'price_input_per_million_usd', 'price_output_per_million_usd', 'usd_to_bdt',
    ];

    private static ?array $saved = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        $root = explode('.', $key)[0];

        if (in_array($root, self::EDITABLE, true)) {
            $saved = self::saved();
            if (array_key_exists($root, $saved)) {
                return data_get([$root => $saved[$root]], $key, $default);
            }
        }

        return config('hisabdali.ai.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return list<string> */
    public static function list(string $key): array
    {
        return array_values(array_map('strval', (array) self::get($key, [])));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $v = array_values((array) self::get($key));

        return [(int) ($v[0] ?? 0), (int) ($v[1] ?? 0)];
    }

    public static function enabled(): bool
    {
        return (bool) self::get('enabled');
    }

    public static function featureEnabled(string $feature): bool
    {
        return (bool) (self::features()[$feature] ?? false);
    }

    /** Every feature switch; one added after the admin last saved starts with its config value (batch 11). @return array<string, mixed> */
    public static function features(): array
    {
        return array_replace((array) self::DEFAULTS['features'], (array) config('hisabdali.ai.features', []), (array) (self::saved()['features'] ?? []));
    }

    /** Price per million tokens, or null when not set. */
    public static function price(string $which): ?float
    {
        $v = self::get('price_'.$which.'_per_million_usd');

        return $v === null || $v === '' ? null : (float) $v;
    }

    public static function rate(): ?float
    {
        $v = self::get('usd_to_bdt');

        return $v === null || $v === '' ? null : (float) $v;
    }

    public static function budget(): ?float
    {
        $v = self::get('platform_monthly_budget_usd');

        return $v === null || $v === '' ? null : (float) $v;
    }

    /** Now in Asia/Dhaka. */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now((string) self::get('timezone', 'Asia/Dhaka'));
    }

    /** First day of the current month in Asia/Dhaka, as Y-m-d. */
    public static function month(?CarbonImmutable $at = null): string
    {
        return ($at ?? self::now())->startOfMonth()->toDateString();
    }

    // ---------------------------------------------------------------- saved values

    /** @return array<string, mixed> starting values of the editable keys */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::EDITABLE as $key) {
            $out[$key] = config('hisabdali.ai.'.$key, self::DEFAULTS[$key]);
        }

        return $out;
    }

    /** @return array<string, mixed> the editable values now in force */
    public static function editable(): array
    {
        return ['features' => self::features()] + array_replace(self::defaults(), self::saved());
    }

    /** Store the admin's values with a reason; every changed value is audited with old and new. */
    public static function save(array $values, string $reason): array
    {
        return DB::transaction(function () use ($values, $reason) {
            $old = self::editable();
            $new = array_replace($old, array_intersect_key($values, array_flip(self::EDITABLE)));
            $new['features'] = array_map('boolval', array_replace((array) self::DEFAULTS['features'], (array) $new['features']));

            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$saved = $new;

            $changes = [];
            foreach ($new as $key => $value) {
                if (json_encode($old[$key] ?? null) !== json_encode($value)) {
                    $changes[$key] = [$old[$key] ?? null, $value];
                }
            }

            if ($changes === []) {
                return [];
            }

            Audit::record('admin.setting.updated', $setting,
                summary: __('ai_settings.audit', ['count' => Display::number((string) count($changes))]),
                changes: $changes,
                meta: ['reason' => $reason, 'group' => 'ai'],
                business: false);

            return $changes;
        });
    }

    /** Use these editable values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$saved = $values;
    }

    public static function flush(): void
    {
        self::$saved = null;
    }

    private static function saved(): array
    {
        if (self::$saved !== null) {
            return self::$saved;
        }

        try {
            $value = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            $value = [];
        }

        return self::$saved = array_intersect_key($value, array_flip(self::EDITABLE));
    }
}
