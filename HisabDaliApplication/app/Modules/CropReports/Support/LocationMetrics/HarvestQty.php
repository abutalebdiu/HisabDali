<?php

namespace App\Modules\CropReports\Support\LocationMetrics;

use Illuminate\Support\Facades\DB;

/**
 * agri.harvest.harvest_qty: Σ main-line qty_base of posted harvests (kg,
 * FR-M08.04-02), by crop. Season and crop year: the harvests of that
 * period's cycles whatever their date; month: harvests dated in it.
 * Added by hand.
 */
final class HarvestQty extends FarmMetric
{
    public function values(string $businessId, array $period): array
    {
        $q = DB::table('harvests as h')->join('operations as o', 'o.id', '=', 'h.operation_id')
            ->where('h.business_id', $businessId)->where('h.status', 'posted')->where('h.line_role', 'main');

        match ($period['kind']) {
            'month' => $q->whereBetween('h.harvested_on', [$period['from'], $period['to']]),
            'season' => $q->where('o.crop_year', $period['crop_year'])->where('o.season_key', $period['season']),
            default => $q->where('o.crop_year', $period['crop_year']),
        };

        return $q->get(['h.asset_id', 'o.asset_id as cycle_asset_id', 'o.crop_id', 'h.qty_base'])
            ->map(fn ($r) => [
                'asset_id' => ($r->asset_id ?? $r->cycle_asset_id) ? (string) ($r->asset_id ?? $r->cycle_asset_id) : null,
                'dimension' => self::cropDimension($r->crop_id),
                'value' => (float) $r->qty_base,
            ])->all();
    }
}
