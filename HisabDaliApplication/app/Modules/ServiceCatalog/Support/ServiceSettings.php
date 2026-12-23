<?php

namespace App\Modules\ServiceCatalog\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M81.01 to M81.05 The rules of service booking, set by the admin at
 * /admin/settings/services and kept as the settings row "services.settings"
 * over the starting values of config('hisabdali.services'). Limits of prices
 * start off and cannot be on without a number; SMS cost HisabDali money and
 * start off too. Added by hand (batch 22).
 */
final class ServiceSettings
{
    public const KEY = 'services.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // New bookings are taken (1 or 0).
        'open' => 1,
        // Minutes a provider has to answer; days ahead that can be picked; hours that must lie before a slot begins.
        'confirm_minutes' => 30,
        'days_ahead' => 30,
        'lead_hours' => 2,
        'quantity_max' => 10,
        'slots' => ['09-11', '11-13', '14-16', '16-18', '18-20'],
        // Days of warranty where neither the service nor its kind says something else.
        'warranty_days' => 7,
        'photos_max' => 5,
        // M81.02 Limits of what a provider may ask (their numbers stand at the kind and the option), and the hint of a price.
        'limits_on' => 0,
        'suggest_on' => 0,
        'visit_limit_on' => 0,
        'visit_max_paisa' => null,
        // SMS paid by HisabDali: the buyer when a provider confirms, the buyer when another one must be picked, the provider when a booking comes.
        'sms_confirmed' => 0,
        'sms_pick' => 0,
        'sms_new' => 0,
        'sms_daily_max' => 200,
    ];

    /** [least, most] of the numbers on the form. */
    public const RANGES = [
        'confirm_minutes' => [5, 1440], 'days_ahead' => [1, 180], 'lead_hours' => [0, 72], 'quantity_max' => [1, 100],
        'warranty_days' => [0, 365], 'photos_max' => [0, 10], 'sms_daily_max' => [0, 100000],
    ];

    public const SWITCHES = ['open', 'limits_on', 'suggest_on', 'visit_limit_on', 'sms_confirmed', 'sms_pick', 'sms_new'];

    public const SMS = ['sms_confirmed', 'sms_pick', 'sms_new'];

    /** Most time slots of a day. */
    public const SLOTS_MAX = 12;

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_filter(array_intersect_key((array) config('hisabdali.services'), self::EDITABLE), fn ($v) => $v !== null));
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

    /** A setting of the admin, or a fixed value of config('hisabdali.services'). */
    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.services.'.$key);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** @param array<string, mixed> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = [];
            $show = fn (mixed $v) => is_array($v) ? implode(', ', $v) : (string) $v;

            foreach ($new as $key => $value) {
                if ($show($old[$key] ?? null) !== $show($value)) {
                    $changes[$key] = [$show($old[$key] ?? null), $show($value)];
                }
            }

            Audit::record('platform.service.settings.updated', $setting,
                summary: __('service_settings.audit.saved', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
