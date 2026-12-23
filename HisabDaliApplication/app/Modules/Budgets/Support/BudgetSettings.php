<?php

namespace App\Modules\Budgets\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M23.07 When a business is warned (/panel/budgets/settings), kept as
 * businesses.settings "budgets" over the starting values of
 * config('hisabdali.budgets'), and the limits that are config only. Added by
 * hand (batch 23).
 */
final class BudgetSettings
{
    /** Starting values of what a business changes itself: warned or not, and at how many percent the first and the second time. */
    public const EDITABLE = ['notice' => 1, 'first' => 80, 'second' => 100];

    /** Config only. */
    private const FIXED = [
        // The look of the evening.
        'job_time' => '20:30',
        // An expense of last month still warns until this day of the new month.
        'late_days' => 7,
        // How far ahead and back a budget can be set.
        'ahead_months' => 12,
        'back_months' => 24,
        // Months behind the suggestion.
        'average_months' => 3,
        // The guess for the end of the month: from this day on, and only for a heading with cost on so many days.
        'pace_from_day' => 5,
        'pace_days' => 3,
        // Highest percent of a warning.
        'percent_max' => 200,
        'months_per_page' => 12,
        'card_rows' => 4,
        // Types of business that read the words of a household.
        'home_types' => ['personal', 'family', 'mess', 'assistant'],
    ];

    /** @return array{notice: int, first: int, second: int} */
    public static function of(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['budgets'] ?? []);

        return array_map('intval', array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.budgets'), self::EDITABLE), array_intersect_key($saved, self::EDITABLE)));
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.budgets.'.$key, self::FIXED[$key] ?? null);
    }

    /** Does this business read the words of a household? */
    public static function isHome(Business $business): bool
    {
        return in_array((string) $business->type, (array) self::get('home_types'), true);
    }

    /** @param array{notice: int, first: int, second: int} $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $row->forceFill(['settings' => ['budgets' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);

            if (($changes = Audit::compare($old, $new)) !== []) {
                Audit::record('core.report.budget.settings', $row, summary: __('budgets.audit.settings', [], 'bn'), changes: $changes, business: $row);
            }
        });
    }
}
