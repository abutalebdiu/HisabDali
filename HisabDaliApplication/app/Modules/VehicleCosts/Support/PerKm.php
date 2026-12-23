<?php

namespace App\Modules\VehicleCosts\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\AssetCare\Models\AssetReading;
use Carbon\CarbonImmutable;

/**
 * M37.05 What one km cost: the km between two readings, and only the costs
 * of the days between those two. The first reading is the last one before
 * the days asked for, else the first one in them. Nothing is said while the
 * vehicle has not run enough. Added by hand (batch 24).
 */
final class PerKm
{
    /** @return array{from: string, to: string, km: float, cost: int, paisa: int}|null */
    public static function of(Business $business, Asset $vehicle, string $from, string $to): ?array
    {
        $rows = fn () => AssetReading::query()->withoutGlobalScope('business')->standing()->where('asset_id', $vehicle->getKey())->where('kind', AssetReading::KM);
        $first = $rows()->where('read_on', '<', $from)->orderByDesc('read_on')->orderByDesc('total')->first() ?? $rows()->whereBetween('read_on', [$from, $to])->orderBy('read_on')->orderBy('total')->first();
        $last = $rows()->where('read_on', '<=', $to)->orderByDesc('read_on')->orderByDesc('total')->first();

        if ($first === null || $last === null || ($km = (float) $last->total - (float) $first->total) < max(1, (float) VehicleCostSettings::get('km_least'))) {
            return null;
        }

        $begin = CarbonImmutable::parse($first->read_on)->addDay()->toDateString();
        $end = CarbonImmutable::parse($last->read_on)->toDateString();

        if ($begin > $end) {
            return null;
        }

        // Without depreciation (M33.05, batch 25): it is written once for a whole period, and no km would explain it.
        $money = VehicleMoney::of($business, [(string) $vehicle->getKey()], $begin, $end)[(string) $vehicle->getKey()];
        $cost = $money['cost'] - (VehicleMoney::kinds($money)[VehicleCostSettings::WEAR] ?? 0);

        return ['from' => $begin, 'to' => $end, 'km' => $km, 'cost' => $cost, 'paisa' => (int) round($cost / $km)];
    }
}
