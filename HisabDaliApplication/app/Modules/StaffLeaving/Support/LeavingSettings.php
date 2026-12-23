<?php

namespace App\Modules\StaffLeaving\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M79.11 What a business sets about people leaving
 * (/panel/staff_leaving/settings), kept as businesses.settings
 * "staff_leaving", and the fixed limits that are config only. The days of
 * the law themselves are LeavingRules. Added by hand (batch 26).
 */
final class LeavingSettings
{
    /** Starting values of what the business changes. */
    public const EDITABLE = [
        // Kinds of leave whose days left are paid when somebody goes (hr_leave_kinds.id); none at the start.
        'leave_kinds' => [],
        // A day of leave left is worth a thirtieth of: gross (the whole pay of a month) or wage (basic and the allowances ticked below).
        'leave_by' => 'gross',
        // Allowances that count as wage for compensation and notice, beside the basic (house, medical or pay_items.id): dearness and ad hoc pay, says the law. null = those the business ticked for gratuity (M79.10).
        'wage_allowances' => null,
        // Who checked a settlement does not approve it while somebody else could.
        'two_people' => 1,
        // Own days instead of those of the law: why => ['notice' => [who => days], 'years' => [from => days]].
        'own_days' => [],
        // Which lawyer or HR specialist looked at the rules, and when; until then the page says that nobody has.
        'confirmed_by' => null,
        'confirmed_on' => null,
    ];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'FS',
        'certificate_prefix' => 'EC',
        // Days of pay in a month: a day is a thirtieth.
        'month_days' => 30,
        'pay_within_days' => 30,
        // The last day can lie this many days ahead (notice is running) while it is only a draft.
        'ahead_days' => 200,
        // Months before the last one whose salary may still be open.
        'months_back' => 2,
        'hand_max' => 20,
        // Most for one sum, taka; most days of notice or for a year of service.
        'max_taka' => 100000000,
        'days_max' => 365,
        'reason' => [3, 200],
        // The ledger wants at least this many letters for a reversal.
        'reverse_reason' => [10, 200],
        // A notice this many working-calendar days before the last day to pay, and on it; again once when it is over.
        'remind_days' => [5, 0],
        'remind_over_days' => 30,
        'job_time' => '08:40',
        'per_page' => 25,
    ];

    /** @return array<string, mixed> */
    public static function of(Business $business): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) (($business->settings ?? [])['staff_leaving'] ?? []), self::EDITABLE));
    }

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.staff_leaving.'.$key, data_get(self::FIXED, $key));
    }

    public static function isConfirmed(Business $business): bool
    {
        return filled(self::of($business)['confirmed_by']) && filled(self::of($business)['confirmed_on']);
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $row->forceFill(['settings' => ['staff_leaving' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('hr.leaving.settings', $row, summary: __('staff_leaving.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
