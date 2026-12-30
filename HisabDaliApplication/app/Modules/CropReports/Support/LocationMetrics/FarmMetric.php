<?php

namespace App\Modules\CropReports\Support\LocationMetrics;

use App\Modules\LocationReports\Support\LocationMetric;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Shared parts of the farm metrics that the agri modules declare for the
 * location-wise platform report (FR-M23.04-03, BR-M23.04-02). Added by
 * hand. Plain queries (no business scope: the nightly job has no open
 * business). Period rule for crop metrics [PROPOSED]: a season or crop year
 * takes the cycles of its own season_key and crop_year; a month takes the
 * cycles that started in it and the harvests dated in it.
 */
abstract class FarmMetric implements LocationMetric
{
    /** Crop cycles of the business in the period, not deleted. */
    protected function cycles(string $businessId, array $period): Builder
    {
        $q = DB::table('operations')->where('business_id', $businessId)->where('operation_type', 'crop_cycle')->whereNull('deleted_at');

        return match ($period['kind']) {
            'month' => $q->whereBetween('starts_on', [$period['from'], $period['to']]),
            'season' => $q->where('crop_year', $period['crop_year'])->where('season_key', $period['season']),
            default => $q->where('crop_year', $period['crop_year']),
        };
    }

    /** Active plots at the period's end. */
    protected function plots(string $businessId, array $period): Builder
    {
        return DB::table('assets')->where('business_id', $businessId)->where('asset_type', 'land')->where('status', 'active')
            ->where('created_at', '<', \Carbon\CarbonImmutable::parse($period['to'], 'Asia/Dhaka')->addDay()->utc());
    }

    protected static function cropDimension(?string $cropId, ?string $season = null): string
    {
        $crop = 'crop:'.($cropId ?: 'other');

        return $season ? $crop.'|season:'.$season : $crop;
    }
}
