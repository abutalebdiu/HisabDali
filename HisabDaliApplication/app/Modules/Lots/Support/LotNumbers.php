<?php

namespace App\Modules\Lots\Support;

use App\Modules\Stock\Support\Numbers;
use App\Modules\Stock\Support\StockSettings;
use App\Support\Numbering\Highest;
use Illuminate\Support\Facades\DB;

/**
 * Numbers PREFIX-YY-SRV0-NNNN for lots ("LT-26-SRV0-0001", BR-M09.03-05)
 * and lot splits ("LA-26-SRV0-0003", SA before batch 27), the same shape and fiscal year as
 * the batch-3 stock papers (App\Modules\Stock\Support\Numbers). A device's
 * sequence past 9999 goes on with five digits. Added by hand.
 */
final class LotNumbers
{
    public static function next(string $businessId, string $table, string $prefix, string $date, string $column = 'number'): string
    {
        $tail = '-'.Numbers::year($date).'-'.StockSettings::get('web_device_code').'-';

        return DB::transaction(function () use ($businessId, $table, $prefix, $tail, $column) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();

            return $prefix.$tail.str_pad((string) (Highest::of($table, $column, $prefix, $tail, $businessId) + 1), 4, '0', STR_PAD_LEFT);
        });
    }
}
