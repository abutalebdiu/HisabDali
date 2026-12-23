<?php

namespace App\Modules\Operations\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Ledger\Support\LedgerSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M41.01 Operation numbers: PREFIX-YY-DEVICE-NNNN, for example
 * "CC-26-SRV0-0007" (SRS R1 Part 3a M41.01 `code`, FR-M41.01-02). YY is the
 * fiscal year in which the operation starts (fiscal_year_start_month,
 * July); DEVICE is the phone's short id, "SRV0" for web entries (M25
 * stand-in). Added by hand.
 *
 * Call inside the transaction that saves the operation: the business row is
 * locked for update, so two saves at once never get the same number, and a
 * deleted operation's number is never given again (soft-deleted rows are
 * counted). UNIQUE (business_id, code) stays the final guard.
 */
final class OperationCodes
{
    public static function next(Business|string $business, string $type, string|\DateTimeInterface $startsOn, ?string $device = null): string
    {
        $businessId = $business instanceof Business ? $business->getKey() : $business;
        $prefix = (string) (OperationSettings::get('prefixes.'.$type) ?: strtoupper(substr($type, 0, 2)));
        $device = strtoupper((string) ($device ?: OperationSettings::get('code_device')));
        $tail = '-'.self::year($startsOn).'-'.$device.'-';
        $stem = $prefix.$tail;
        // A type whose prefix changed counts on after its old numbers, so that "trip 7" is one trip only (batch 26).
        $old = (array) OperationSettings::get('old_prefixes', []);
        $stems = [$stem, ...array_map(fn ($was) => $was.$tail, (array) ($old[$type] ?? []))];

        return DB::transaction(function () use ($businessId, $stem, $stems) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();

            $max = 0;

            foreach (Operation::withoutGlobalScopes()->withTrashed()->where('business_id', $businessId)
                ->where(fn ($q) => collect($stems)->each(fn ($s) => $q->orWhere('code', 'like', $s.'%')))->pluck('code') as $code) {
                if (preg_match('/-(\d+)$/', (string) $code, $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }

            return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
        });
    }

    /** Two-digit fiscal year of a date: 20/11/2026 → "26", 10/03/2027 → "26" (July start). */
    public static function year(string|\DateTimeInterface $date): string
    {
        $date = CarbonImmutable::parse($date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date);
        $start = (int) LedgerSettings::get('fiscal_year_start_month');
        $year = (int) $date->format('Y');

        if ($start > 1 && (int) $date->format('n') < $start) {
            $year--;
        }

        return substr((string) $year, -2);
    }
}
