<?php

namespace App\Modules\FishSales\Support;

use Carbon\CarbonImmutable;

/** M85.04 Values of the pages of harvests and sales of fish; config('hisabdali.fish_sales.…') wins over these. Added by hand (batch 47). */
final class FishSaleSettings
{
    public const DEFAULTS = [
        // 1 maund.
        'maund_kg' => 40,
        // Rows of ponds and kinds on one form: shown at once, and at most.
        'rows' => 3,
        'rows_max' => 12,
        // Fish that were sent and have no slip after so many days stand on top of the list.
        'late_days' => 3,
        'late_shown' => 10,
        'per_page' => 25,
        'parties_max' => 500,
        'reason_min' => 5,
        'crates_max' => 10000,
        // Cycles that ended so many days ago still stand in the filter of the report.
        'report_rows' => 200,
    ];

    /** Costs of a harvest paid by oneself, and the heading each stands on: a code of the chart of a farm, or "transport" and "commission" (other costs) as a sale of animals has them. */
    public const COSTS = ['net' => 'commission', 'labour' => '5140', 'ice' => 'commission', 'carriage' => 'transport', 'other' => 'commission'];

    public static function get(string $key): mixed
    {
        return config('hisabdali.fish_sales.'.$key, data_get(self::DEFAULTS, $key));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
