<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Business;

/** M33.05 For the page that closes a year: periods of it whose depreciation is not written. Added by hand (batch 25). */
final class YearLook
{
    /** @return list<string> names of the periods, oldest first */
    public static function names(string $businessId, string $endsOn): array
    {
        $business = Business::query()->find($businessId);

        return $business === null || $endsOn > DepreciationSettings::today() ? [] : array_map(fn (array $p) => Runs::label($p['kind'], $p['starts_on'], $p['ends_on']), Runs::waiting($business, $endsOn)['periods']);
    }
}
