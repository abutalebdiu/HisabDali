<?php

namespace App\Modules\Commission\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M18.02, M18.09, M18.12 What the admin sets at /admin/commission/settings,
 * kept as the settings row "commission.settings" over the starting values of
 * config('hisabdali.commission'). The owner's rule (Plan 08): every amount is
 * the admin's and starts off, so commission is off, with no percent, no VAT
 * on it and no tax at source, until the owner and the tax adviser say so.
 * Added by hand (batch 14).
 */
final class CommissionSettings
{
    public const KEY = 'commission.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        'enabled' => false,
        // VAT HisabDali adds to its commission, and tax it takes at source of the price of goods sold, percent.
        'vat_percent' => '0',
        'tax_percent' => '0',
        // Taka a seller may owe (0 = no limit), the part of it at which they are warned, and the days over it before their products go off.
        'due_limit' => 2000,
        'warn_percent' => 80,
        'limit_days' => 3,
        // Days to pay a monthly invoice.
        'pay_days' => 7,
    ];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'CI',
        'number_pad' => 6,
        'per_page' => 25,
        // The seller hears of an unpaid invoice this many days before its last day.
        'remind_days' => 2,
        'job_time' => '01:10',
        // Reasons of the admin, characters.
        'reason' => [3, 200],
        // The most time that can be given at once, days.
        'extra_days_max' => 90,
    ];

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.commission'), self::EDITABLE));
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
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.commission.'.$key, self::FIXED[$key] ?? null);
    }

    public static function enabled(): bool
    {
        return (bool) self::get('enabled');
    }

    public static function limitPaisa(): int
    {
        return (int) self::get('due_limit') * 100;
    }

    /** "7.5" as hundredths of a percent, 750. */
    public static function bp(string $key): int
    {
        return (int) round((float) self::get($key) * 100);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values, string $reason): void
    {
        DB::transaction(function () use ($values, $reason) {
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

            Audit::record('platform.commission.settings.updated', $setting,
                summary: __('commission_settings.audit.updated', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, meta: ['reason' => $reason], business: false);
        });

        // Another limit counts at once, for everybody.
        SellerStanding::run();
    }
}
