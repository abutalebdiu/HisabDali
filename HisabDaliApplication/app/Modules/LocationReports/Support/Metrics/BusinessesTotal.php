<?php

namespace App\Modules\LocationReports\Support\Metrics;

use App\Modules\LocationReports\Support\LocationMetric;

/** businesses_total: the business itself, when it counts in the period at all (the job checks that). Added by hand. */
final class BusinessesTotal implements LocationMetric
{
    public function values(string $businessId, array $period): array
    {
        return [['asset_id' => null, 'dimension' => '', 'value' => 1.0]];
    }
}
