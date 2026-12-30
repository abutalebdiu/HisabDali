<?php

namespace App\Modules\AiCredits\Support;

use App\Models\Setting;
use App\Modules\Ai\Support\AiSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M32.07 AI credit settings: config('hisabdali.ai_credits.<key>'), else the
 * default here. Added by hand. What the admin changes at
 * /admin/ai_credit_settings (EDITABLE) is kept in the settings row
 * "ai_credits.settings" and wins over config:
 *
 *  - selling: businesses can buy packs (credit already bought always works);
 *  - default_cost: credits for one AI draft;
 *  - costs: another cost for one feature, such as a draft from a photo
 *    (feature => credits); a feature that is not on the list costs
 *    default_cost;
 *  - low_balance_alert: the owner gets a notice at this many credits left
 *    (0 = only when it is used up).
 *
 * How money is sent and how a transaction ID looks are the SMS purchase
 * settings (SmsPurchaseSettings), so HisabDali's numbers live in one place.
 */
final class AiCreditSettings
{
    public const KEY = 'ai_credits.settings';

    public const EDITABLE = ['selling', 'default_cost', 'costs', 'low_balance_alert'];

    public const DEFAULTS = [
        // Starting values the admin changes.
        'selling' => true,
        'default_cost' => 1,
        'costs' => ['photo_draft' => 2, 'crop_photo' => 2, 'ad_writer' => 2],
        'low_balance_alert' => 10,
        // Limits of those values.
        'cost_range' => [1, 100],
        'low_balance_range' => [0, 10000],
        // Pack form.
        'name_min' => 2,
        'name_max' => 60,
        'credits_max' => 100000,
        'sort_max' => 999,
        // Buying.
        'quantity_max' => 10,
        'cancel_after_days' => 7,
        'number_prefix' => 'CB',
        'number_pad' => 5,
        // Free credit and corrections by the admin.
        'grant_max' => 10000,
        'reason' => [3, 200],
        'business_search_max' => 20,
        // Pages.
        'use_days' => 14,
        'entries_per_page' => 20,
        // Average real cost of a draft, beside the pack prices, over this many months.
        'cost_months' => 2,
    ];

    /** @var array<string, mixed>|null */
    private static ?array $saved = null;

    public static function get(string $key): mixed
    {
        if (in_array($key, self::EDITABLE, true) && array_key_exists($key, self::saved())) {
            return self::saved()[$key];
        }

        return config('hisabdali.ai_credits.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    public static function selling(): bool
    {
        return (bool) self::get('selling');
    }

    /** Credits one draft of this feature costs, never below 1. */
    public static function cost(?string $feature): int
    {
        $costs = (array) self::get('costs');

        return max(1, (int) ($costs[(string) $feature] ?? self::get('default_cost')));
    }

    /** The AI features there are (M36.01 switches), for the cost form and the owner's page. @return list<string> */
    public static function features(): array
    {
        return array_values(array_map('strval', array_keys(AiSettings::features())));
    }

    /** Feature name in the page language, or its key when the AI module has no words for it. */
    public static function featureLabel(string $feature): string
    {
        $key = 'ai_settings.features.'.$feature;
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : $feature;
    }

    /** @return array<string, mixed> the values now in force */
    public static function editable(): array
    {
        $out = [];
        foreach (self::EDITABLE as $key) {
            $out[$key] = self::get($key);
        }

        return $out;
    }

    /** Store the admin's values with a reason; false when nothing changed. */
    public static function save(array $values, string $reason): bool
    {
        return DB::transaction(function () use ($values, $reason) {
            $old = self::editable();
            $new = array_replace($old, array_intersect_key($values, array_flip(self::EDITABLE)));
            $changes = [];

            foreach ($new as $key => $value) {
                if (json_encode($old[$key]) !== json_encode($value)) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            if ($changes === []) {
                return false;
            }

            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$saved = $new;

            Audit::record('platform.billing.ai_credit_settings.updated', $setting,
                summary: __('ai_credit_settings.audit', ['count' => Display::number((string) count($changes))]),
                changes: $changes, meta: ['reason' => $reason], business: false);

            return true;
        });
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$saved = $values;
    }

    public static function flush(): void
    {
        self::$saved = null;
    }

    /** @return array<string, mixed> */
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
