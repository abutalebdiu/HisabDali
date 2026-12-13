<?php

namespace App\Modules\LocationReports\Support;

/**
 * M23.04 A metric of the location-wise platform report (FR-M23.04-03). Core
 * declares its own (businesses_total, businesses_active, members); other
 * modules declare theirs under "location_metrics" in their reports.php and
 * Core names none of them. Added by hand.
 *
 * values() returns, for one business and one period, the contributions:
 * the asset the figure belongs to (a plot; null = the business's own
 * place), the dimension ('' or 'crop:<id>' or 'crop:<id>|season:<key>')
 * and the value (count, শতাংশ or kg). It must read with plain queries (no
 * business scope) and never write.
 *
 * $period: kind (month, season, crop_year), key, from, to (Y-m-d), season
 * (season key or null), crop_year (int or null).
 */
interface LocationMetric
{
    /** @return list<array{asset_id: ?string, dimension: string, value: float}> */
    public function values(string $businessId, array $period): array;
}
