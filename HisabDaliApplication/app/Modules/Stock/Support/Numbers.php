<?php

namespace App\Modules\Stock\Support;

use App\Modules\Ledger\Support\LedgerSettings;
use App\Support\Numbering\Highest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Voucher numbers PREFIX-YY-DEVICE-NNNN for stock and harvest papers:
 * "OS-26-SRV0-0001" (opening, OB before batch 28), "SA-26-SRV0-0003" (adjustment),
 * "HV-26-SRV0-0012" (harvest). YY is the fiscal year (July start,
 * ledger fiscal_year_start_month), DEVICE "SRV0" for web entries until the
 * phone sync gives device ids (M25 stand-in). Stand-in for the voucher
 * numbering of M13.12.
 *
 * Call inside the transaction that saves the record: the business row is
 * locked for update, so two saves never get the same number; the unique
 * index on (business_id, number) stays the last guard.
 */
final class Numbers
{
    public static function next(string $businessId, string $table, string $kind, string $date, string $column = 'number'): string
    {
        $prefix = (string) StockSettings::get('prefixes.'.$kind);
        $tail = '-'.self::year($date).'-'.StockSettings::get('web_device_code').'-';

        return DB::transaction(function () use ($businessId, $table, $prefix, $tail, $column) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();

            return $prefix.$tail.str_pad((string) (Highest::of($table, $column, $prefix, $tail, $businessId) + 1), 4, '0', STR_PAD_LEFT);
        });
    }

    /** Two-digit fiscal year: 20/11/2026 → "26", 10/03/2027 → "26". */
    public static function year(string $date): string
    {
        $d = CarbonImmutable::parse($date);
        $start = (int) (LedgerSettings::get('fiscal_year_start_month') ?: 7);
        $year = (int) $d->format('Y');

        if ($start > 1 && (int) $d->format('n') < $start) {
            $year--;
        }

        return substr((string) $year, -2);
    }
}
