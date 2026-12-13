<?php

namespace App\Modules\CropReports\Support;

/**
 * M23.01 Crop cost and yield report (RPT-11), the crop cycle summary sheet
 * (RPT-12) and the farm dashboard cards. Added by hand. Each value is
 * config('hisabdali.crop_reports.<key>') when set there (block reported to
 * the lead), else the default here.
 */
final class CropReportSettings
{
    public const DEFAULTS = [
        // FR-M23.01-01: groupings of PG-A56, cycle and crop from M08.04, the rest new.
        'group_by' => ['cycle', 'crop', 'plot', 'season', 'crop_year'],
        'default_group_by' => 'cycle',
        // M08.04 filter "status": the statuses shown when none is chosen.
        'default_statuses' => ['active', 'harvesting', 'completed'],
        // FR-M23.01-04: at most this many crop years side by side.
        'max_crop_years' => 5,
        // FR-M23.01-07 crop display unit (BR-M09.01-04) and its kg value when no
        // unit value is set for the business (UnitConversion resolve first).
        'display_unit' => 'maund',
        'display_unit_kg' => 40,
        // report.export_max_rows (MSG-M23.06-04).
        'export_max_rows' => 5000,
        // Cards: running crop cycles (farm.running_cycle_statuses) and how many rows (dashboard.cycles_max).
        'running_statuses' => ['active', 'harvesting'],
        'card_rows' => 3,
        // Business types that get the farm cards and the crop reports.
        'business_types' => ['farm'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.crop_reports.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** @return list<string> */
    public static function list(string $key): array
    {
        return array_values(array_map('strval', (array) self::get($key)));
    }
}
