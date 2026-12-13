<?php

namespace App\Modules\CropReports\Support\LocationMetrics;

/** agri.farm.plots: active plots at the period's end (count, no dimension). Added by hand. */
final class Plots extends FarmMetric
{
    public function values(string $businessId, array $period): array
    {
        return $this->plots($businessId, $period)->get(['id'])
            ->map(fn ($r) => ['asset_id' => (string) $r->id, 'dimension' => '', 'value' => 1.0])->all();
    }
}
