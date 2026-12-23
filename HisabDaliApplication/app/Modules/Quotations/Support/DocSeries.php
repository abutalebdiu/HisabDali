<?php

namespace App\Modules\Quotations\Support;

use App\Modules\Stock\Support\Numbers;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Numbering\Highest;
use Illuminate\Support\Facades\DB;

/**
 * Per-business numbers for papers that are not vouchers: quotations (QT-),
 * estimates (ES-), sales orders (OR-, before batch 27 SO-) and delivery challans (DC-, M12.09),
 * in the voucher format PREFIX-YY-DEVICE-NNNN (FR-M13.12-06; YY = fiscal
 * year of the date, DEVICE = the web device code). The business row is
 * locked for update so two saves never get the same number; the unique
 * index (business_id, column) stays the last guard. Added by hand.
 */
final class DocSeries
{
    public static function next(string $businessId, string $table, string $column, string $prefix, string $date): string
    {
        $tail = '-'.Numbers::year($date).'-'.VoucherSettings::get('web_device_code').'-';
        $digits = max(4, (int) VoucherSettings::get('sequence_digits'));

        return DB::transaction(function () use ($businessId, $table, $column, $prefix, $tail, $digits) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();

            return $prefix.$tail.str_pad((string) (Highest::of($table, $column, $prefix, $tail, $businessId) + 1), $digits, '0', STR_PAD_LEFT);
        });
    }
}
