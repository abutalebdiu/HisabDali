<?php

namespace App\Modules\PaymentSecurity\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M26.09 How long a passed payment security test and a signature count: the admin's, kept as the settings row "payment_security.settings" over the starting values here. Added by hand (batch 16). */
final class SecuritySettings
{
    public const KEY = 'payment_security.settings';

    public const EDITABLE = [
        // Days a passed test counts, and days a signed point counts from the day it was done.
        'valid_days' => 180,
        'sign_days' => 365,
    ];

    /** Config only (config hisabdali.payment_security.*). */
    private const FIXED = [
        'valid_range' => [30, 366],
        'sign_range' => [30, 730],
        // The super admins hear so many days before the test ends, because then nobody can pay online any more.
        'remind_days' => [14, 3, 1],
        'job_time' => '08:10',
        // A payment to look at may wait so many hours; admins who can move money must be so many.
        'review_hours' => 24,
        'min_admins' => 2,
        'per_page' => 15,
        // Places where a key of a payment company must not stand; of a log only the last so many MB are read.
        'scan' => null,
        'scan_mb' => 20,
    ];

    /** @return array{valid_days: int, sign_days: int} */
    public static function all(): array
    {
        $saved = [];

        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No settings table yet.
        }

        return array_map(intval(...), array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.payment_security'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.payment_security.'.$key) ?? self::FIXED[$key] ?? null;
    }

    /** @param array<string, int> $values */
    public static function save(array $values, string $reason): void
    {
        DB::transaction(function () use ($values, $reason) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            $changes = [];

            foreach ($new as $key => $value) {
                if ($old[$key] !== $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.payment_security.settings', $setting, summary: __('payment_security.audit.settings', [], 'bn'), changes: $changes, meta: ['reason' => $reason], business: false);
        });
    }
}
