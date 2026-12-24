<?php

namespace App\Modules\CoopProfit\Support;

/**
 * M49.05 Fixed figures of sharing the profit, over config('hisabdali.coop_profit').
 *
 * "law": section 34 of the Cooperative Societies Act 2001 (bdlaws.minlaw.gov.bd,
 * act 876), looked up on 24 December 2026, to be confirmed by a lawyer; in
 * hundredths of a percent of the net profit, for a registered cooperative
 * only. Added by hand (batch 31).
 */
final class ProfitSettings
{
    private const DEFAULTS = [
        'law' => ['reserve' => 1500, 'bad' => 1000, 'dev' => 300, 'other_most' => 1000, 'losses' => 5000],
        // Members on one voucher; more of them get a second one.
        'chunk' => 400,
        // Members on one page of paying out.
        'per_page' => 100,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.coop_profit.'.$key, data_get(self::DEFAULTS, $key));
    }
}
