<?php

namespace App\Modules\LocationReports\Support;

use App\Models\Business;
use App\Modules\LocationReports\Models\LocationStat;
use App\Modules\Operations\Models\JobRun;
use App\Modules\Reports\Support\ModuleSwitch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M23.04 The nightly job "report:location-stats" (FR-M23.04-01 to -05,
 * -08, -10). Added by hand. Register in routes/console.php (batch report):
 *
 *     Schedule::call(fn () => \App\Modules\LocationReports\Support\LocationStatsJob::run())
 *         ->dailyAt('02:00')->timezone('Asia/Dhaka')->name('report-location-stats')->withoutOverlapping();
 *
 * For each period of StatsPeriods::forRebuild() and each business that
 * counts (not closed, not an excluded type, registered by the period's
 * end), every metric of LocationMetrics is asked for the business's
 * contributions (module metrics only when that module is on for the
 * business). Each contribution is added to its place and every place above
 * it (LocationTree), per business type, metric and dimension, with the set
 * of businesses that made it. A crop dimension is also added to the
 * dimension '' (all crops), with its own distinct business count. Then all
 * rows of the period are replaced in one transaction, so a reader sees the
 * old or the new period, never a mix. No business id is written.
 *
 * One job_runs row per run. STAND-IN for NTF-10: a failure is logged as an
 * error (and the job_runs row is "failed"); the admin page shows the last
 * complete rebuild with MSG-M23.04-04.
 */
final class LocationStatsJob
{
    public const NAME = 'report.location_stats';

    /**
     * @param  list<array>|null  $periods  periods to rebuild (null: the nightly list); a hand rebuild of one older period passes it here
     * @return array{periods: int, businesses: int, rows: int}
     */
    public static function run(?string $today = null, ?array $periods = null): array
    {
        $today ??= CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $periods ??= StatsPeriods::forRebuild($today);
        $run = JobRun::query()->create(['job' => self::NAME, 'run_for' => $today, 'started_at' => now()]);
        $counts = ['periods' => 0, 'businesses' => 0, 'rows' => 0];

        try {
            LocationTree::flush();
            LocationMetrics::flush();

            foreach ($periods as $period) {
                [$businesses, $rows] = self::rebuild($period);
                $counts['periods']++;
                $counts['businesses'] = max($counts['businesses'], $businesses);
                $counts['rows'] += $rows;
            }

            $run->forceFill(['status' => JobRun::DONE, 'counts' => $counts, 'finished_at' => now()])->save();
        } catch (\Throwable $e) {
            $run->forceFill(['status' => JobRun::FAILED, 'counts' => $counts, 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now()])->save();
            Log::error('report.location_stats failed', ['error' => $e->getMessage()]);

            throw $e;
        }

        return $counts;
    }

    /** Rebuild one period. @return array{0: int, 1: int} businesses counted, rows written */
    public static function rebuild(array $period): array
    {
        $metrics = LocationMetrics::all();
        $acc = [];
        $seen = 0;

        Business::query()
            ->whereNotIn('status', (array) LocationReportSettings::get('excluded_statuses'))
            ->when((array) LocationReportSettings::get('excluded_types') !== [], fn ($q) => $q->whereNotIn('type', (array) LocationReportSettings::get('excluded_types')))
            ->where('created_at', '<', \Carbon\CarbonImmutable::parse($period['to'], 'Asia/Dhaka')->addDay()->utc())
            ->chunkById((int) LocationReportSettings::get('batch'), function ($chunk) use ($metrics, $period, &$acc, &$seen) {
                foreach ($chunk as $business) {
                    $home = LocationTree::ofBusiness($business->district, $business->upazila);

                    if ($home === []) {
                        continue;
                    }

                    $seen++;
                    $bid = (string) $business->getKey();
                    $type = (string) $business->type;
                    $assets = null;

                    foreach ($metrics as $key => $entry) {
                        if ($entry['module'] !== 'core.report' && $entry['module'] !== null && ! ModuleSwitch::on($business, (string) $entry['module'])) {
                            continue;
                        }

                        foreach ((new $entry['provider'])->values($bid, $period) as $v) {
                            $places = $home;

                            if (! empty($v['asset_id'])) {
                                $assets ??= self::assetPlaces($bid);
                                $places = $assets[(string) $v['asset_id']] ?? $home;
                            }

                            $dims = $v['dimension'] === '' ? [''] : [$v['dimension'], ''];

                            foreach ($places as [$level, $id]) {
                                foreach ($dims as $dim) {
                                    $k = implode('|', [$level, $id, $type, $key, $dim]);
                                    $acc[$k] ??= ['location_type' => $level, 'location_id' => $id, 'business_type_key' => $type, 'metric' => $key, 'dimension' => $dim, 'value' => 0.0, 'businesses' => []];
                                    $acc[$k]['value'] += (float) $v['value'];
                                    $acc[$k]['businesses'][$bid] = true;
                                }
                            }
                        }
                    }
                }
            });

        $now = now();
        $rows = array_map(fn ($a) => [
            'period_kind' => $period['kind'],
            'period_key' => $period['key'],
            'location_id' => $a['location_id'],
            'location_type' => $a['location_type'],
            'business_type_key' => $a['business_type_key'],
            'metric' => $a['metric'],
            'dimension' => $a['dimension'],
            'value' => number_format(max(0, $a['value']), 4, '.', ''),
            'business_count' => count($a['businesses']),
            'computed_at' => $now,
        ], array_values($acc));

        DB::transaction(function () use ($period, $rows) {
            LocationStat::query()->where('period_kind', $period['kind'])->where('period_key', $period['key'])->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                LocationStat::query()->insert($chunk);
            }
        });

        return [$seen, count($rows)];
    }

    /** asset id => places of the business's plots that have a place of their own. */
    private static function assetPlaces(string $businessId): array
    {
        $out = [];

        foreach (DB::table('assets')->where('business_id', $businessId)->get(['id', 'union_id', 'upazila_id', 'district_id']) as $a) {
            $places = LocationTree::ofAsset($a->union_id, $a->upazila_id, $a->district_id);

            if ($places !== null) {
                $out[(string) $a->id] = $places;
            }
        }

        return $out;
    }
}
