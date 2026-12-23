<?php

namespace App\Modules\Loans\Support;

use App\Models\Business;
use App\Modules\Operations\Support\OperationCodes;
use App\Modules\Operations\Support\OperationSettings;
use App\Support\Numbering\Highest;
use Illuminate\Support\Facades\DB;

/**
 * Loan numbers: LN, DN, LD or DG-YY-DEVICE-NNNN (§3.0.10 with the type's
 * prefix, BR-M13.05-01), for example "LN-26-SRV0-0001". The loan's number
 * is its operation's code, so it is counted over operations (soft-deleted
 * rows too) the same way OperationCodes does; that class takes its prefix
 * from the operations settings, which have no loan prefixes, hence this
 * small copy. YY is the fiscal year (July) of the start date.
 */
final class LoanCodes
{
    public static function next(Business|string $business, string $kind, string|\DateTimeInterface $startsOn, ?string $device = null): string
    {
        $businessId = $business instanceof Business ? $business->getKey() : $business;
        $prefix = (string) LoanSettings::kind($kind)['prefix'];
        $device = strtoupper((string) ($device ?: OperationSettings::get('code_device')));
        $tail = '-'.OperationCodes::year($startsOn).'-'.$device.'-';

        return DB::transaction(function () use ($businessId, $prefix, $tail) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();

            return $prefix.$tail.str_pad((string) (Highest::of('operations', 'code', $prefix, $tail, (string) $businessId) + 1), 4, '0', STR_PAD_LEFT);
        });
    }
}
