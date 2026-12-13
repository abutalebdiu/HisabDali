<?php

namespace App\Modules\Profile\Support;

use App\Modules\ProfitLoss\Support\ProfitPeriod;

/**
 * M01.04 Period of the combined summary (§10): this_month (default),
 * this_season, this_fy, or custom with from and to. The dates follow
 * ProfitPeriod (M13.06) so both pages give the same figures. Added by hand.
 */
final class SummaryPeriod
{
    /** @return array{preset: string, from: string, to: string, error: ?string} */
    public static function resolve(?string $preset, ?string $from, ?string $to): array
    {
        $presets = (array) ProfileSettings::get('summary_presets');
        $preset = in_array($preset, $presets, true) ? $preset : (string) ProfileSettings::get('summary_default');

        return ProfitPeriod::resolve($preset, $from, $to);
    }
}
