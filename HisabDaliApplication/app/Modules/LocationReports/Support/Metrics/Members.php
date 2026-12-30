<?php

namespace App\Modules\LocationReports\Support\Metrics;

use App\Modules\LocationReports\Support\LocationMetric;
use Illuminate\Support\Facades\DB;

/**
 * members (BR-M23.04-02): active memberships of the business at the
 * period's end; a person in two businesses counts twice. STAND-IN: the
 * membership's start date is its created_at. Added by hand.
 */
final class Members implements LocationMetric
{
    public function values(string $businessId, array $period): array
    {
        $n = DB::table('memberships')->where('business_id', $businessId)->where('status', 'active')
            ->where('created_at', '<', \Carbon\CarbonImmutable::parse($period['to'], 'Asia/Dhaka')->addDay()->utc())->count();

        return $n > 0 ? [['asset_id' => null, 'dimension' => '', 'value' => (float) $n]] : [];
    }
}
