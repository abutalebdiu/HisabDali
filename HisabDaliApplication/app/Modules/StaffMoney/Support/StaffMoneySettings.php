<?php

namespace App\Modules\StaffMoney\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M79.06, M79.09 What a business sets about advances
 * (/panel/staff_advances/settings), kept as businesses.settings
 * "staff_money" over the starting values of config('hisabdali.staff_money'),
 * and the fixed limits that are config only. Added by hand (batch 19).
 */
final class StaffMoneySettings
{
    /** Starting values of what the business changes. */
    public const EDITABLE = [
        // Employees ask for an advance with their own login.
        'self_ask' => 0,
        // Most that somebody may have out, percent of a month's pay; 0 = no limit.
        'limit_percent' => 100,
        // More than that: "warn" says so and lets it be, "refuse" does not give it.
        'over' => 'warn',
    ];

    public const RANGES = ['limit_percent' => [0, 1200]];

    /** Config only. */
    private const FIXED = [
        'accounts' => ['owed' => '2020', 'advance' => '1110'],
        // SA and SP before batch 28: a stock adjustment and a payment to a supplier begin like that.
        'advance_prefix' => 'EA',
        'payment_prefix' => 'EP',
        'number_pad' => 4,
        'per_page' => 25,
        // Most instalments of an advance.
        'months_max' => 60,
        // Letters of a reason (least, most); the ledger wants 10 for undoing something.
        'reason' => [3, 200],
        'undo_reason' => [10, 200],
        // People paid in one go; requests an employee may have waiting.
        'people_max' => 300,
        'waiting_max' => 2,
        // Lines of a statement on one page.
        'lines_max' => 2000,
    ];

    /** @return array{self_ask: int, limit_percent: int, over: string} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['staff_money'] ?? []);

        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.staff_money'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE));
    }

    /** A fixed limit. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.staff_money.'.$key, data_get(self::FIXED, $key));
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $row->forceFill(['settings' => ['staff_money' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, $new);

            if ($changes !== []) {
                Audit::record('hr.salary.settings', $row, summary: __('staff_money.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
