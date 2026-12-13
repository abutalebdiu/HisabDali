<?php

namespace App\Modules\CropReports\Support\LocationMetrics;

/** agri.crop_cycle.cycles: crop cycles of the period, by crop and season (count). Added by hand. */
final class Cycles extends FarmMetric
{
    public function values(string $businessId, array $period): array
    {
        return $this->cycles($businessId, $period)->get(['asset_id', 'crop_id', 'season_key'])
            ->map(fn ($r) => ['asset_id' => $r->asset_id ? (string) $r->asset_id : null, 'dimension' => self::cropDimension($r->crop_id, $r->season_key), 'value' => 1.0])->all();
    }
}
