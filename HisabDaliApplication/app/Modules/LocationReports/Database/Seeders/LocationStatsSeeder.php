<?php

namespace App\Modules\LocationReports\Database\Seeders;

use App\Modules\LocationReports\Support\LocationStatsJob;
use Illuminate\Database\Seeder;

/**
 * M23.04 Fills report_location_stats once from the seeded businesses, so
 * PG-D22 has figures on a fresh database before the first nightly run.
 * Safe to run again: each period is deleted and rebuilt in one
 * transaction. Run last (after the demo businesses, plots and cycles).
 * Added by hand.
 */
class LocationStatsSeeder extends Seeder
{
    public function run(): void
    {
        $result = LocationStatsJob::run();

        $this->command?->info('report_location_stats: '.json_encode($result, JSON_UNESCAPED_UNICODE));
    }
}
