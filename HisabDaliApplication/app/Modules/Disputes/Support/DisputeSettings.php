<?php

namespace App\Modules\Disputes\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M20.02 The time limits of disputes, set by the admin at
 * /admin/disputes/settings and kept as the settings row "disputes.settings"
 * over the starting values of config('hisabdali.disputes'). Added by hand
 * (batch 16).
 */
final class DisputeSettings
{
    public const KEY = 'disputes.settings';

    /** Starting values of what the admin changes. */
    public const EDITABLE = [
        // Hours the seller has to answer, and HisabDali to decide after that.
        'answer_hours' => 48,
        'decide_hours' => 72,
        // Days to appeal (0 = the first decision is final at once), for the seller to give the money back, and for the buyer to say it did not come.
        'appeal_days' => 3,
        'pay_days' => 3,
        'confirm_days' => 7,
        // Days after a refused return or a closed complaint in which a dispute can start.
        'ask_days' => 7,
        // When a return counts as not answered (hours) and not finished (days).
        'return_answer_hours' => 48,
        'return_finish_days' => 7,
        // Days the buyer has to send the goods back once HisabDali said so; the seller cannot refuse before.
        'send_days' => 7,
    ];

    public const RANGES = [
        'answer_hours' => [1, 720], 'decide_hours' => [1, 720], 'appeal_days' => [0, 30], 'pay_days' => [1, 30], 'confirm_days' => [1, 60], 'ask_days' => [1, 60],
        'return_answer_hours' => [1, 720], 'return_finish_days' => [1, 60], 'send_days' => [1, 60],
    ];

    /** Config only. Pictures are those of complaints (ComplaintSettings). */
    private const FIXED = [
        'number_prefix' => 'DS',
        'number_pad' => 6,
        'per_page' => 25,
        // Letters of a message and of a decision (least, most).
        'body' => [5, 2000],
        'note' => [5, 1000],
        'send_per_minute' => 10,
        'batch' => 500,
    ];

    private static ?array $current = null;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.disputes'), self::EDITABLE));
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
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.disputes.'.$key, self::FIXED[$key] ?? null);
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

            Audit::record('platform.dispute.settings.updated', $setting,
                summary: __('dispute.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
