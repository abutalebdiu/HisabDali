<?php

namespace App\Modules\LocationReports\Support;

/**
 * M23.04 Location-wise report settings (platform_settings report.location_*
 * of the SRS). Each value is config('hisabdali.location_report.<key>') when
 * set there (block reported to the lead), else the default here. Added by
 * hand.
 */
final class LocationReportSettings
{
    public const DEFAULTS = [
        // report.location_stats_hour: the nightly rebuild runs at 02:00 Asia/Dhaka (routes/console.php).
        'stats_time' => '02:00',
        // report.location_min_businesses [PROPOSED, OI-137]: cells of fewer businesses are hidden.
        'min_businesses' => 5,
        // report.location_active_days: a business is active with an entry in the last N days of the period.
        'active_days' => 30,
        // report.location_months_back: month periods rebuilt besides the current one.
        'months_back' => 13,
        // Business statuses left out (FR-M23.04-08). STAND-IN: businesses.exclude_from_stats does not exist
        // yet; the types listed here (test, demo) are left out instead.
        'excluded_statuses' => ['closed', 'deleted'],
        'excluded_types' => [],
        // Default metrics of PG-D22.
        'default_metrics' => ['businesses_total', 'businesses_active', 'members'],
        // Businesses read per batch by the job.
        'batch' => 1000,
        // RPT-14: levels of the business report and the default.
        'business_levels' => ['village', 'union', 'upazila', 'district'],
        'business_default_level' => 'village',
        // report.export_max_rows.
        'export_max_rows' => 5000,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.location_report.'.$key) ?? data_get(self::DEFAULTS, $key);
    }
}
