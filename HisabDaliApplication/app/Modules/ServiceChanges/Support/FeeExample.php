<?php

namespace App\Modules\ServiceChanges\Support;

use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Stock\Support\Num;

/**
 * M81.14 "If it were like this": a job of ৳1,000 labour and ৳500 parts, and who
 * gets what of it with these settings. Reckoned as the bill is
 * (ServiceBills\Support\BillFigures). Reads only. Added by hand (batch 23).
 */
final class FeeExample
{
    public const LABOUR = 100000;

    public const PARTS = 50000;

    /** Percent of the example while the admin has given none. */
    public const PERCENT = 10;

    /**
     * @param  array<string, mixed>  $s  as ServiceSettings keeps them
     * @return array{percent: float, real: bool, base: int, commission: int, vat: int, job_fee: int, buyer_fee: int, ours: int, buyer: int, keeps: int} real = false: commission is off, the figures only show how it would be
     */
    public static function of(array $s): array
    {
        $real = (bool) ($s['commission_on'] ?? false) && (float) ($s['commission_percent'] ?? 0) > 0;
        $percent = (float) ($s['commission_percent'] ?? 0) > 0 ? (float) $s['commission_percent'] : (float) self::PERCENT;
        $base = self::LABOUR + (($s['commission_base'] ?? '') === 'all' ? self::PARTS : 0);
        $commission = Num::mulDiv($base, (int) round($percent * 100), 10000);
        $vat = Num::mulDiv($commission, CommissionSettings::bp('vat_percent'), 10000);
        $fee = fn (string $key) => ($s[$key.'_on'] ?? false) ? max(0, (int) ($s[$key.'_paisa'] ?? 0)) : 0;
        [$job, $buyer] = [$fee('job_fee'), $fee('buyer_fee')];

        return ['percent' => $percent, 'real' => $real, 'base' => $base, 'commission' => $commission, 'vat' => $vat, 'job_fee' => $job, 'buyer_fee' => $buyer,
            'ours' => $commission + $vat + $job + $buyer, 'buyer' => self::LABOUR + self::PARTS + $buyer, 'keeps' => self::LABOUR + self::PARTS - $commission - $vat - $job];
    }
}
