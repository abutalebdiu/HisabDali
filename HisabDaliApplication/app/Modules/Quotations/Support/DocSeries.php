<?php

namespace App\Modules\Quotations\Support;

use App\Modules\Stock\Support\Numbers;
use App\Modules\Vouchers\Support\VoucherSettings;
use Illuminate\Support\Facades\DB;

/**
 * Per-business numbers for papers that are not vouchers: quotations (QT-),
 * estimates (ES-), sales orders (SO-) and delivery challans (DC-, M12.09),
 * in the voucher format PREFIX-YY-DEVICE-NNNN (FR-M13.12-06; YY = fiscal
 * year of the date, DEVICE = the web device code). The business row is
 * locked for update so two saves never get the same number; the unique
 * index (business_id, column) stays the last guard. Added by hand.
 */
final class DocSeries
{
    public static function next(string $businessId, string $table, string $column, string $prefix, string $date): string
    {
        $stem = $prefix.'-'.Numbers::year($date).'-'.VoucherSettings::get('web_device_code').'-';
        $digits = max(4, (int) VoucherSettings::get('sequence_digits'));

        return DB::transaction(function () use ($businessId, $table, $column, $stem, $digits) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();

            $max = 0;

            foreach (DB::table($table)->where('business_id', $businessId)->where($column, 'like', $stem.'%')->pluck($column) as $number) {
                if (preg_match('/-(\d+)$/', (string) $number, $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }

            return $stem.str_pad((string) ($max + 1), $digits, '0', STR_PAD_LEFT);
        });
    }
}
