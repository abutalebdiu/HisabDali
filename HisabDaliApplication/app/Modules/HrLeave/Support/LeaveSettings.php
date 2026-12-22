<?php

namespace App\Modules\HrLeave\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M79.03 What a business sets about leave (/panel/hr_leave/settings), kept as
 * businesses.settings "leave" over the starting values of
 * config('hisabdali.leave'), and the fixed limits that are config only.
 * Added by hand (batch 19).
 */
final class LeaveSettings
{
    /** Starting values of what the business changes. */
    public const EDITABLE = [
        // Employees ask for leave with their own login.
        'self_request' => 1,
        // More than is left, too early or too long at once: "warn" lets the one who approves decide, "refuse" does not take it.
        'over' => 'warn',
        // A day marked "leave" in the attendance without a leave here: with pay (1) or without (0).
        'unnamed_paid' => 1,
    ];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'L',
        'number_pad' => 4,
        'per_page' => 25,
        // How long ago leave may have begun, and how far ahead it may lie, in days.
        'back_days' => 120,
        'ahead_days' => 400,
        // Longest leave in days, first to last.
        'longest' => 370,
        // Letters of a reason or note (least, most).
        'reason' => [3, 300],
        'note' => [3, 200],
        'paper_kb' => 6144,
        'paper_side' => 1600,
        'paper_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        // Requests an employee may have waiting at the same time.
        'waiting_max' => 5,
    ];

    /** @return array{self_request: int, over: string, unnamed_paid: int} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['leave'] ?? []);

        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.leave'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE));
    }

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.leave.'.$key, self::FIXED[$key] ?? null);
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            self::write($row, $new);
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('hr.leave.settings', $row, summary: __('hr_leave.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }

    /** Keeps what else stands under "leave". On the locked row. @param array<string, mixed> $values */
    public static function write(Business $row, array $values): void
    {
        $settings = (array) ($row->settings ?? []);
        $row->forceFill(['settings' => ['leave' => $values + (array) ($settings['leave'] ?? [])] + $settings])->save();
    }
}
