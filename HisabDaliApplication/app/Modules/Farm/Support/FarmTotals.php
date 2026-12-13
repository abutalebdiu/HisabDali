<?php

namespace App\Modules\Farm\Support;

use App\Models\Asset;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M05.01 / M05.02 Land figures worked out on reading, never stored
 * (FR-M05.01-03, BR-M05.01-02): area by how it is held, land under crop,
 * planned, free, and the main crops of the last year. Every figure is in
 * শতাংশ (area_dec); pages show it in the business's display unit.
 *
 * Crop cycles are the operations table of the Operations / CropCycles
 * modules (operation_type crop_cycle). The figures read it only when it is
 * there, so the farm page works before those modules are migrated.
 * Added by hand.
 */
class FarmTotals
{
    /**
     * @return array{total: float, own: float, lease: float, borga: float, plots: int, unknown: int}
     */
    public static function land(string $businessId): array
    {
        $rows = Asset::query()->withoutGlobalScope('business')->where('business_id', $businessId)
            ->where('asset_type', 'land')->where('status', Asset::ACTIVE)
            ->groupBy('ownership')
            ->get(['ownership', DB::raw('COALESCE(SUM(area_dec), 0) AS dec'), DB::raw('COUNT(*) AS n'), DB::raw('SUM(CASE WHEN area_dec IS NULL THEN 1 ELSE 0 END) AS unknown')]);

        $out = ['total' => 0.0, 'own' => 0.0, 'lease' => 0.0, 'borga' => 0.0, 'plots' => 0, 'unknown' => 0];
        foreach ($rows as $row) {
            $dec = round((float) $row->dec, 4);
            if (array_key_exists($row->ownership, $out)) {
                $out[$row->ownership] = $dec;
            }
            $out['total'] += $dec;
            $out['plots'] += (int) $row->n;
            $out['unknown'] += (int) $row->unknown;
        }
        $out['total'] = round($out['total'], 4);

        return $out;
    }

    /**
     * Land in use: under crop (running cycles) and planned, in শতাংশ, for
     * the business or one plot. free = max(0, total − under crop).
     *
     * @return array{used: float, planned: float, free: float, available: bool}
     */
    public static function use(string $businessId, float $total, ?string $assetId = null): array
    {
        if (! self::cyclesReady()) {
            return ['used' => 0.0, 'planned' => 0.0, 'free' => $total, 'available' => false];
        }

        $sum = fn (array $statuses) => round((float) self::cycles($businessId, $assetId)->whereIn('status', $statuses)->sum('area_dec'), 4);
        $used = $sum((array) config('hisabdali.farm.running_cycle_statuses', ['active', 'harvesting']));
        $planned = $sum((array) config('hisabdali.farm.planned_cycle_statuses', ['planned']));

        return ['used' => $used, 'planned' => $planned, 'free' => max(0.0, round($total - $used, 4)), 'available' => true];
    }

    /**
     * Main crops: up to main_crops_max crops of cycles started in the last
     * main_crops_days, by area (FR-M05.01-04).
     *
     * @return list<string> crop names in the page language
     */
    public static function mainCrops(string $businessId): array
    {
        if (! self::cyclesReady() || ! Schema::hasTable('crops')) {
            return [];
        }

        $since = CarbonImmutable::now('Asia/Dhaka')->subDays((int) config('hisabdali.farm.main_crops_days', 365))->toDateString();
        $name = app()->getLocale() === 'bn' ? 'crops.name_bn' : 'crops.name_en';

        return self::cycles($businessId)
            ->join('crops', 'crops.id', '=', 'operations.crop_id')
            ->where('operations.starts_on', '>=', $since)
            ->whereNotIn('operations.status', ['abandoned'])
            ->groupBy('crops.id', $name)
            ->orderByRaw('SUM(COALESCE(operations.area_dec, 0)) DESC')
            ->limit((int) config('hisabdali.farm.main_crops_max', 3))
            ->pluck($name)
            ->map(fn ($n) => (string) $n)
            ->all();
    }

    /** Running cycles on a plot, for the plot page: code, title, area. */
    public static function runningCycles(string $businessId, string $assetId): array
    {
        if (! self::cyclesReady()) {
            return [];
        }

        return self::cycles($businessId, $assetId)
            ->whereIn('status', [...(array) config('hisabdali.farm.running_cycle_statuses', ['active', 'harvesting']), ...(array) config('hisabdali.farm.planned_cycle_statuses', ['planned'])])
            ->orderBy('starts_on')
            ->limit(20)
            ->get(['id', 'code', 'title', 'status', 'area_dec', 'starts_on'])
            ->all();
    }

    private static function cycles(string $businessId, ?string $assetId = null)
    {
        return DB::table('operations')
            ->where('operations.business_id', $businessId)
            ->where('operations.operation_type', 'crop_cycle')
            ->when(Schema::hasColumn('operations', 'deleted_at'), fn ($q) => $q->whereNull('operations.deleted_at'))
            ->when($assetId, fn ($q) => $q->where('operations.asset_id', $assetId));
    }

    private static function cyclesReady(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('operations') && Schema::hasColumn('operations', 'area_dec');
    }

    /** Every farm figure at once, for the farm page (PG-A16). */
    public static function business(Business $business): array
    {
        $land = self::land((string) $business->getKey());

        return $land + ['use' => self::use((string) $business->getKey(), $land['total']), 'main_crops' => self::mainCrops((string) $business->getKey())];
    }
}
