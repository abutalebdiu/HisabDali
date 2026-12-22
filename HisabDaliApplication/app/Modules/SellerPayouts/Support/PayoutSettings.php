<?php

namespace App\Modules\SellerPayouts\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M18.08, M18.11 What the admin sets at /admin/seller_payouts/settings, kept as the settings row "payouts.settings" over config('hisabdali.payouts'). Added by hand (batch 16). */
final class PayoutSettings
{
    public const KEY = 'payouts.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // One admin agrees, another one sends.
        'two_people' => true,
        // Drafts are made each morning; they move nothing.
        'auto_make' => true,
        // Taka, less waits for the next order.
        'min_taka' => 100,
        // What the seller owes HisabDali for other orders (paid at the door) is kept out of it.
        'offset_dues' => false,
        // Hours before money may go to a new account.
        'wait_hours' => 48,
    ];

    /** Config only. */
    private const FIXED = ['number_prefix' => 'PO', 'number_pad' => 6, 'per_page' => 25, 'job_time' => '08:00'];

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.payouts'), self::EDITABLE));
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
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.payouts.'.$key, self::FIXED[$key] ?? null);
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
                if ($old[$key] != $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.payout.settings.updated', $setting, summary: __('seller_payout.audit.settings', ['count' => Display::number(count($changes))], 'bn'),
                changes: $changes, meta: ['reason' => $reason], business: false);
        });
    }
}
