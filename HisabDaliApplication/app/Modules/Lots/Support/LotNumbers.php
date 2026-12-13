<?php

namespace App\Modules\Lots\Support;

use App\Modules\Stock\Support\Numbers;
use App\Modules\Stock\Support\StockSettings;
use Illuminate\Support\Facades\DB;

/**
 * Numbers PREFIX-YY-SRV0-NNNN for lots ("LT-26-SRV0-0001", BR-M09.03-05)
 * and lot splits ("SA-26-SRV0-0003"), the same shape and fiscal year as
 * the batch-3 stock papers (App\Modules\Stock\Support\Numbers). A device's
 * sequence past 9999 goes on with five digits. Added by hand.
 */
final class LotNumbers
{
    public static function next(string $businessId, string $table, string $prefix, string $date, string $column = 'number'): string
    {
        $stem = $prefix.'-'.Numbers::year($date).'-'.StockSettings::get('web_device_code').'-';

        return DB::transaction(function () use ($businessId, $table, $stem, $column) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();

            $max = 0;

            foreach (DB::table($table)->where('business_id', $businessId)->where($column, 'like', $stem.'%')->pluck($column) as $number) {
                if (preg_match('/^'.preg_quote($stem, '/').'(\d+)$/', (string) $number, $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }

            return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
        });
    }
}
