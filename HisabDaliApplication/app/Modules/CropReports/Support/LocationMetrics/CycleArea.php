<?php

namespace App\Modules\CropReports\Support\LocationMetrics;

/** agri.crop_cycle.cycle_area: Σ operations.area_dec of the period's cycles, by crop and season (শতাংশ). Added by hand. */
final class CycleArea extends FarmMetric
{
    public function values(string $businessId, array $period): array
    {
        return $this->cycles($businessId, $period)->whereNotNull('area_dec')->get(['asset_id', 'crop_id', 'season_key', 'area_dec'])
            ->map(fn ($r) => ['asset_id' => $r->asset_id ? (string) $r->asset_id : null, 'dimension' => self::cropDimension($r->crop_id, $r->season_key), 'value' => (float) $r->area_dec])->all();
    }
}
