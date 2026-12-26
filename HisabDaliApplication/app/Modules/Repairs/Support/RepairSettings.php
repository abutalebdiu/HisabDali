<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M63.03 What a repair table sets for itself, kept as businesses.settings
 * "repairs" over the starting values of config('hisabdali.repairs.defaults'),
 * and the limits that are config only. Added by hand (batch 38).
 */
final class RepairSettings
{
    private const START = [
        // Without the customer's yes to the price no parts and no repair, when no price was told at the counter.
        'ask_yes' => 1,
        // Days of warranty on the repair itself; 0 = none.
        'warranty_days' => 0,
        // Days a finished thing is kept, for the line on the slip; 0 = no line.
        'collect_days' => 30,
        // More words on the slip, the owner's own.
        'terms' => '',
        // Rows of the product list for the work, the fee for looking and parts in words (RepairItems).
        'items' => [],
    ];

    private const FIXED = [
        'warranty_days_max' => 730,
        'collect_days_max' => 365,
        'terms_max' => 1000,
        'faults_max' => 40,
        'parts_max' => 30,
        'due_days_max' => 365,
        'price_max_taka' => 9999999,
        // Ready and not collected: in the list after so many days, on top after so many.
        'waits_days' => 7,
        'waits_long_days' => 30,
        // Months after a ticket is closed the IMEI or serial is cut to its last four.
        'imei_months' => 24,
        'per_page' => 30,
        'board_max' => 40,
        // Hours of the morning in which the notice of the day goes.
        'news_hours' => [8, 11],
        // The chips a new shop starts with.
        'faults' => [],
    ];

    /** Kept, but no choice of a person: not in the change log. */
    private const QUIET = ['items'];

    /** @return array{ask_yes: int, warranty_days: int, collect_days: int, terms: string, items: array<string, string>} */
    public static function of(Business $business): array
    {
        $start = array_replace(self::START, (array) config('hisabdali.repairs.defaults'));

        return array_replace($start, array_intersect_key((array) (($business->settings ?? [])['repairs'] ?? []), $start));
    }

    /** A fixed limit or list. */
    public static function get(string $key): mixed
    {
        return config('hisabdali.repairs.'.$key, self::FIXED[$key] ?? null);
    }

    /** Only keys with a starting value are taken; the rest of the settings stays. @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $given = array_intersect_key($values, $old);

            if ($given === []) {
                return;
            }

            $saved = array_replace((array) (($row->settings ?? [])['repairs'] ?? []), $given);
            $row->forceFill(['settings' => ['repairs' => $saved] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare(array_diff_key($old, array_flip(self::QUIET)), array_diff_key(self::of($row), array_flip(self::QUIET)));

            if ($changes !== []) {
                Audit::record('commerce.phone_shop.repair.settings', $row, summary: __('repairs.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
