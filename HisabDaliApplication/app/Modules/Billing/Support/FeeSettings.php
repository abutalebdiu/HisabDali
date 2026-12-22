<?php

namespace App\Modules\Billing\Support;

use App\Models\Setting;
use App\Modules\Billing\Models\BillingPlan;
use App\Support\Access\Permissions;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M32.09 Fee system settings (platform settings billing.*), kept as the
 * settings row "billing.settings" like the shop rules (App\Models\Setting,
 * App\Modules\Settings\ShopRules). With no row the starting values of
 * BillingSettings apply. Added by hand.
 *
 *  - all() / get(): saved values over the starting values;
 *  - save($values, $reason): stores them, audits every changed value with
 *    old and new (platform.billing.settings.updated, BR-M32.09-02) and,
 *    when the fee system goes from off to on, starts the trial of every
 *    business that has none (Subscriptions::turnOnForAll, BR-M32.10-01);
 *  - a change of trial_days or grace_days counts only for trials and grace
 *    periods that start later: running ones keep their stored dates
 *    (BR-M32.09-01).
 */
final class FeeSettings
{
    public const KEY = 'billing.settings';

    /** Values the admin changes; everything else in BillingSettings is config only. */
    public const EDITABLE = [
        'enabled', 'trial_days', 'grace_days', 'invoice_mode', 'free_module_keys',
        'plans', 'multi_discount_enabled', 'second_business_discount', 'third_business_discount',
        // Batch 10 (M32.03): VAT on the fee and who the invoice is from.
        'vat_percent', 'issuer_name', 'issuer_address', 'issuer_bin',
    ];

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::EDITABLE as $key) {
            $out[$key] = BillingSettings::get($key);
        }

        return $out;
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

        return self::$current = self::merge($saved);
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : self::merge($values);
    }

    public static function flush(): void
    {
        self::$current = null;
    }

    public static function enabled(): bool
    {
        return (bool) self::get('enabled');
    }

    public static function trialDays(): int
    {
        return (int) self::get('trial_days');
    }

    public static function graceDays(): int
    {
        return (int) self::get('grace_days');
    }

    /**
     * The active plans. Batch 10 (M32.01): they live in billing_plans, read
     * through Plans; the list in the settings is only the fallback while
     * that table does not exist.
     *
     * @return list<array{key: string, name_bn: string, name_en: string, price_paisa: int}>
     */
    public static function plans(): array
    {
        $plans = Plans::active();

        return $plans->isEmpty() ? array_values((array) self::get('plans')) : $plans->map(fn ($p) => self::planRow($p))->values()->all();
    }

    /** One plan by key, archived ones too (a business may still be on it). */
    public static function plan(?string $key): ?array
    {
        if ($plan = Plans::find($key)) {
            return self::planRow($plan);
        }

        foreach ((array) self::get('plans') as $plan) {
            if ($plan['key'] === $key) {
                return $plan;
            }
        }

        return null;
    }

    /** @return array{key: string, name_bn: string, name_en: string, price_paisa: int} */
    private static function planRow(BillingPlan $plan): array
    {
        return ['key' => (string) $plan->key, 'name_bn' => (string) $plan->name_bn, 'name_en' => (string) $plan->name_en, 'price_paisa' => (int) $plan->price_paisa];
    }

    /** Plan name in the page language, or the key when unknown. */
    public static function planName(?string $key): string
    {
        $plan = self::plan($key);
        if ($plan === null) {
            return (string) $key;
        }

        return app()->getLocale() === 'en' ? $plan['name_en'] : $plan['name_bn'];
    }

    /**
     * Percent off for the n-th business of one owner that pays a fee (1 = first, M32.13).
     */
    public static function discountFor(int $position): int
    {
        if (! self::get('multi_discount_enabled') || $position < 2) {
            return 0;
        }

        return (int) ($position === 2 ? self::get('second_business_discount') : self::get('third_business_discount'));
    }

    /** Monthly fee in paisa of a plan for the owner's n-th business, after the discount (rounded down to whole paisa). */
    public static function priceFor(string $planKey, int $position = 1): int
    {
        $price = (int) (self::plan($planKey)['price_paisa'] ?? 0);

        return intdiv($price * (100 - self::discountFor($position)), 100);
    }

    /**
     * Module keys the admin may mark as always free: every module key of
     * the permission catalogue except the core ones that can never be
     * switched off (those are always free and not shown, M32.09).
     *
     * @return array<string, string> key => label in the page language
     */
    public static function freeModuleOptions(): array
    {
        $always = (array) BillingSettings::get('always_free_keys');
        $out = [];

        foreach (Permissions::catalogue() as $key => $group) {
            if (! in_array($key, $always, true)) {
                $out[$key] = $group['label'];
            }
        }

        return $out;
    }

    /** True when a module key never costs anything (core or on the admin's free list). */
    public static function isFree(string $moduleKey): bool
    {
        return in_array($moduleKey, (array) BillingSettings::get('always_free_keys'), true)
            || in_array($moduleKey, (array) self::get('free_module_keys'), true);
    }

    /**
     * Store the admin's values (BR-M32.09-02). Returns the number of
     * businesses whose trial started because the fee system was switched on.
     */
    public static function save(array $values, string $reason): int
    {
        return DB::transaction(function () use ($values, $reason) {
            $old = self::all();
            $new = self::merge($values);

            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;

            $changes = self::changes($old, $new);
            Audit::record('platform.billing.settings.updated', $setting,
                summary: __('billing_settings.audit.updated', ['count' => Display::number(count($changes))]),
                changes: $changes,
                meta: ['reason' => $reason],
                business: false);

            $started = 0;
            if (! $old['enabled'] && $new['enabled']) {
                $started = Subscriptions::turnOnForAll();
            }

            return $started;
        });
    }

    /**
     * Old and new value of every changed setting, one line per plan price
     * and name so the log stays readable.
     *
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function changes(array $old, array $new): array
    {
        $flat = function (array $values): array {
            $out = [];
            foreach ($values as $key => $value) {
                if ($key === 'plans') {
                    foreach ((array) $value as $plan) {
                        foreach (['name_bn', 'name_en', 'price_paisa'] as $field) {
                            $out['plans.'.$plan['key'].'.'.$field] = $plan[$field] ?? null;
                        }
                    }
                } elseif ($key === 'free_module_keys') {
                    $list = array_values((array) $value);
                    sort($list);
                    $out[$key] = implode(', ', $list);
                } else {
                    $out[$key] = $value;
                }
            }

            return $out;
        };

        $before = $flat($old);
        $after = $flat($new);
        $changes = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
                $changes[$key] = [$before[$key] ?? null, $after[$key] ?? null];
            }
        }

        return $changes;
    }

    /** Saved values over the starting values, each in its own type. Unknown keys and unknown plans are dropped. */
    private static function merge(array $saved): array
    {
        $defaults = self::defaults();
        $out = array_replace($defaults, array_intersect_key($saved, $defaults));

        $out['enabled'] = (bool) $out['enabled'];
        $out['multi_discount_enabled'] = (bool) $out['multi_discount_enabled'];
        foreach (['trial_days', 'grace_days', 'second_business_discount', 'third_business_discount'] as $key) {
            $out[$key] = (int) $out[$key];
        }
        $out['invoice_mode'] = (string) $out['invoice_mode'];
        $out['vat_percent'] = round((float) $out['vat_percent'], 2);
        foreach (['issuer_name', 'issuer_address', 'issuer_bin'] as $key) {
            $out[$key] = trim((string) $out[$key]);
        }
        $out['free_module_keys'] = array_values(array_unique(array_map('strval', (array) $out['free_module_keys'])));

        // Plans keep the starting list of keys and order; saved names and prices replace the starting ones.
        $savedPlans = [];
        foreach ((array) ($saved['plans'] ?? []) as $plan) {
            if (is_array($plan) && isset($plan['key'])) {
                $savedPlans[(string) $plan['key']] = $plan;
            }
        }
        $plans = [];
        foreach ((array) $defaults['plans'] as $plan) {
            $s = $savedPlans[$plan['key']] ?? [];
            $plans[] = [
                'key' => (string) $plan['key'],
                'name_bn' => (string) ($s['name_bn'] ?? $plan['name_bn']),
                'name_en' => (string) ($s['name_en'] ?? $plan['name_en']),
                'price_paisa' => (int) ($s['price_paisa'] ?? $plan['price_paisa']),
            ];
        }
        $out['plans'] = $plans;

        return $out;
    }
}
