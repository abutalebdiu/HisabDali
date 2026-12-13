<?php

namespace App\Modules\LocationReports\Support\Metrics;

use App\Modules\LocationReports\Support\LocationMetric;
use App\Modules\LocationReports\Support\LocationReportSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * businesses_active (FR-M23.04-08): at least one posted ledger entry or one
 * done field activity dated in the last report.location_active_days days
 * of the period (for a period still running, the end is today). STAND-IN:
 * sync pushes are not logged yet, so they do not count. Added by hand.
 */
final class BusinessesActive implements LocationMetric
{
    public function values(string $businessId, array $period): array
    {
        $to = min($period['to'], CarbonImmutable::now('Asia/Dhaka')->toDateString());
        $from = max($period['from'], CarbonImmutable::parse($to)->subDays((int) LocationReportSettings::get('active_days') - 1)->toDateString());

        $active = DB::table('ledger_entries')->where('business_id', $businessId)->whereBetween('entry_date', [$from, $to])->exists()
            || DB::table('activities')->where('business_id', $businessId)->where('status', 'done')->whereBetween('done_on', [$from, $to])->exists();

        return $active ? [['asset_id' => null, 'dimension' => '', 'value' => 1.0]] : [];
    }
}
