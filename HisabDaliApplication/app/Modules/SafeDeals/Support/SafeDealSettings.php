<?php

namespace App\Modules\SafeDeals\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M80.18 What a super admin sets at /admin/safe_deals/settings, kept as the
 * settings row "safe_deals.settings" over config('hisabdali.safe_deals'). It
 * starts off; sums and the fee have no figure until somebody types one. Days
 * and hours only say how long the two wait for each other. Added by hand
 * (batch 48).
 */
final class SafeDealSettings
{
    public const KEY = 'safe_deals.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        'on' => false,
        // Whole taka; without both nothing can be switched on.
        'min_taka' => null,
        'max_taka' => null,
        // Fee of HisabDali: hundredths of a percent, and who bears it (buyer or seller).
        'fee_on' => false,
        'fee_bp' => null,
        'fee_by' => null,
        // Only sellers with the verified mark (M80.13).
        'verified' => true,
        // Main categories of ads that take no safe deal: homes and land, services, things with papers to transfer, animals.
        'out' => ['property', 'services', 'vehicles', 'animals'],
        'answer_hours' => 24,
        'pay_hours' => 24,
        'hand_days' => 3,
        // With the courier for so long before the seller may ask HisabDali to look.
        'arrive_days' => 7,
        'look_hours' => 48,
        'remind_hours' => 12,
        'appeal_hours' => 48,
        'return_days' => 7,
    ];

    /** [least, most] of the numbers on the form. */
    public const RANGES = ['answer_hours' => [1, 168], 'pay_hours' => [1, 168], 'hand_days' => [1, 30], 'arrive_days' => [1, 60], 'look_hours' => [2, 336], 'remind_hours' => [1, 72], 'appeal_hours' => [1, 336], 'return_days' => [1, 60]];

    /** Config only. account_hours: before a new account is used; stand_days: a disagreement or a payout that waits longer is told to the admins. */
    private const FIXED = ['number_prefix' => 'SD', 'number_pad' => 6, 'per_page' => 25, 'mine_per_page' => 20, 'code_tries' => 5, 'photos' => 4, 'photo_side' => 1600, 'account_hours' => 48, 'stand_days' => 3, 'press_per_minute' => 20, 'batch' => 200];

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.safe_deals'), self::EDITABLE));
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

        return array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.safe_deals.'.$key, self::FIXED[$key] ?? null);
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
            self::$current = null;
            $changes = [];

            foreach ($new as $key => $value) {
                if ($old[$key] !== $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.safe_deal.settings.updated', $setting, summary: __('safe_deals_admin.audit.settings', ['count' => Display::number(count($changes))], 'bn'),
                changes: $changes, meta: ['reason' => $reason], business: false);
        });
    }

    /** The fee of this price, whole paisa, rounded down; 0 while it is off. */
    public static function fee(int $paisa): int
    {
        return self::get('fee_on') && in_array(self::get('fee_by'), ['buyer', 'seller'], true) ? intdiv($paisa * (int) self::get('fee_bp'), 10000) : 0;
    }
}
