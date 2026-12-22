<?php

namespace App\Modules\Billing\Support;

use App\Models\Asset;
use App\Models\Membership;
use App\Modules\Pos\Models\Outlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M32.02 How each add-on is counted, one grouped query per add-on over many
 * businesses. Added by hand. A new add-on (trips, beds, students ...) needs
 * a line in counts() and a row in billing_meters.
 *
 *  - staff:   people who can sign in to the business now, the owner too;
 *  - outlet:  active shops and branches (M14.04);
 *  - vehicle: active vehicles in the asset register (M33.01).
 */
final class MeterCounters
{
    public const KEYS = ['staff', 'outlet', 'vehicle'];

    /**
     * @param  list<string>  $businessIds
     * @return array<string, int> business id => number; a business with none is left out
     */
    public static function counts(string $meterKey, array $businessIds): array
    {
        if ($businessIds === []) {
            return [];
        }

        [$table, $where] = match ($meterKey) {
            'staff' => ['memberships', ['status' => Membership::ACTIVE]],
            'outlet' => ['pos_outlets', ['status' => Outlet::ACTIVE]],
            'vehicle' => ['assets', ['status' => Asset::ACTIVE, 'asset_type' => 'vehicle']],
            default => [null, []],
        };

        if ($table === null || ! Schema::hasTable($table)) {
            return [];
        }

        return DB::table($table)
            ->where($where)
            ->whereIn('business_id', $businessIds)
            ->groupBy('business_id')
            ->selectRaw('business_id, count(*) as units')
            ->pluck('units', 'business_id')
            ->mapWithKeys(fn ($n, $id) => [(string) $id => (int) $n])
            ->all();
    }

    public static function count(string $meterKey, string $businessId): int
    {
        return self::counts($meterKey, [$businessId])[$businessId] ?? 0;
    }
}
