<?php

namespace App\Modules\CropReports\Support\LocationMetrics;

/** agri.farm.plot_area: Σ area of active plots in শতাংশ (no dimension). Added by hand. */
final class PlotArea extends FarmMetric
{
    public function values(string $businessId, array $period): array
    {
        return $this->plots($businessId, $period)->whereNotNull('area_dec')->get(['id', 'area_dec'])
            ->map(fn ($r) => ['asset_id' => (string) $r->id, 'dimension' => '', 'value' => (float) $r->area_dec])->all();
    }
}
