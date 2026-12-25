<?php

namespace App\Modules\Mess\Support;

use App\Models\Business;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M54 What a mess sets for itself: businesses.settings "mess" over the
 * starting values here; fixed limits are config('hisabdali.mess'). A key
 * without a starting value is not kept, so every part writes its keys into
 * START. What costs somebody money (SMS) starts off. Added by hand (batch 33).
 */
final class MessSettings
{
    private const START = [
        // M54.02 (MessMeals): what one meal of each kind counts, in hundredths (0 = the mess has no such meal); members with a login may write their own meals; until which hour of the day before (null = until the manager has checked the day).
        'counts' => ['breakfast' => 50, 'lunch' => 100, 'dinner' => 100],
        'own_meals' => true, 'own_until' => null,
        // M54.05 (MessMoney): how each heading of costs is shared: account id => {way: meal|equal|seat|rent, by_days: bool, out: [member ids]}. Not written = MessMoney\Support\Ways.
        'ways' => [],
        // M54.06: the account by SMS at the end of a month, paid by the mess; off.
        'sms_close' => false,
    ];

    private const FIXED = [
        'members_max' => 200, 'rooms_max' => 100, 'seats_max' => 12, 'money_max' => 10000000, 'per_page' => 50, 'meals_max' => 1000, 'back_days' => 62,
    ];

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        return array_replace(self::START, array_intersect_key((array) (($business->settings ?? [])['mess'] ?? []), self::START));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.mess.'.$key, self::FIXED[$key] ?? null);
    }

    /** Only keys with a starting value are taken; the rest of the settings stays. @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $new = array_replace(self::of($row), array_intersect_key($values, self::START));

            if ($new == self::of($row)) {
                return;
            }

            $row->forceFill(['settings' => ['mess' => $new] + (array) ($row->settings ?? [])])->save();
            Audit::record('home.mess.settings', $row, summary: __('mess.audit.settings', [], 'bn'), meta: ['fields' => array_keys(array_intersect_key($values, self::START))], business: $row);
            $business->setAttribute('settings', $row->settings);
            CurrentBusiness::id() === (string) $row->getKey() && CurrentBusiness::get()->setAttribute('settings', $row->settings);
        });
    }
}
