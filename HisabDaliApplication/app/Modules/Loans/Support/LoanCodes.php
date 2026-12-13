<?php

namespace App\Modules\Loans\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Operations\Support\OperationCodes;
use App\Modules\Operations\Support\OperationSettings;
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
        $stem = $prefix.'-'.OperationCodes::year($startsOn).'-'.$device.'-';

        return DB::transaction(function () use ($businessId, $stem) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();

            $max = 0;

            foreach (Operation::withoutGlobalScopes()->withTrashed()->where('business_id', $businessId)
                ->where('code', 'like', $stem.'%')->pluck('code') as $code) {
                if (preg_match('/-(\d+)$/', (string) $code, $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }

            return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
        });
    }
}
