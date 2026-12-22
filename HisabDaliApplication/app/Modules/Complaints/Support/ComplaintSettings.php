<?php

namespace App\Modules\Complaints\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M20.01 The time limits of complaints, set by the admin at
 * /admin/complaints/settings and kept as the settings row
 * "complaints.settings" over the starting values of
 * config('hisabdali.complaints'). 72 hours comes from the Digital Commerce
 * Operation Guidelines 2021 (Plan 02, limits). Added by hand (batch 15).
 */
final class ComplaintSettings
{
    public const KEY = 'complaints.settings';

    /** Starting values of what the admin changes => [least, most]. */
    public const EDITABLE = [
        // Hours in which a complaint must be settled, and in which the seller must answer before HisabDali looks at it.
        'due_hours' => 72,
        'seller_hours' => 24,
        // Days without an answer of the buyer after which it is closed, and in which a closed one can be opened again.
        'silent_days' => 7,
        'reopen_days' => 7,
        // Days after an order is over in which one can still complain about it.
        'after_days' => 30,
        // Open complaints one person may have at a time.
        'max_open' => 5,
    ];

    public const RANGES = ['due_hours' => [1, 720], 'seller_hours' => [1, 720], 'silent_days' => [1, 60], 'reopen_days' => [0, 60], 'after_days' => [1, 365], 'max_open' => [1, 50]];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'CT',
        'number_pad' => 6,
        'per_page' => 25,
        // Letters of a message (least, most) and of the admin's result.
        'body' => [5, 2000],
        'note' => [3, 500],
        'photos' => 3,
        'photo_kb' => 6144,
        'photo_side' => 1600,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'send_per_minute' => 10,
        'batch' => 500,
    ];

    private static ?array $current = null;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.complaints'), self::EDITABLE));
    }

    /** @return array<string, int> */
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
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.complaints.'.$key, self::FIXED[$key] ?? null);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** @param array<string, int> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = [];

            foreach ($new as $key => $value) {
                if ((int) $old[$key] !== (int) $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.complaint.settings.updated', $setting,
                summary: __('complaint.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
