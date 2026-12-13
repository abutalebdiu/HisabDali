<?php

namespace App\Modules\Vouchers\Support;

use App\Modules\Stock\Support\Numbers;
use Illuminate\Support\Facades\DB;

/**
 * Voucher numbers PREFIX-YY-DEVICE-NNNN (§3.0.10, FR-M13.12-06):
 * "TR-26-SRV0-0001". YY is the fiscal year of the voucher date (July start,
 * Stock Numbers::year), DEVICE is SRV0 for the web and the server.
 *
 * Stand-in for document_sequences: the business row is locked for update
 * inside the create transaction and the highest sequence of the stem in
 * vouchers is raised by one, so two saves never get the same number; the
 * unique index (business_id, number) stays the last guard.
 */
final class VoucherNumbers
{
    public static function next(string $businessId, string $prefix, string $date, ?string $device = null): string
    {
        $device ??= (string) VoucherSettings::get('web_device_code');
        $stem = $prefix.'-'.Numbers::year($date).'-'.$device.'-';
        $digits = max(4, (int) VoucherSettings::get('sequence_digits'));

        return DB::transaction(function () use ($businessId, $stem, $digits) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();

            $max = 0;

            foreach (DB::table('vouchers')->where('business_id', $businessId)->where('number', 'like', $stem.'%')->pluck('number') as $number) {
                if (preg_match('/-(\d+)$/', (string) $number, $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }

            return $stem.str_pad((string) ($max + 1), $digits, '0', STR_PAD_LEFT);
        });
    }

    /** Does a number given by a phone follow PREFIX-YY-DEVICE-NNNN for this prefix and date (rule number_format)? */
    public static function valid(string $number, string $prefix, string $date): bool
    {
        return (bool) preg_match('/^'.preg_quote($prefix, '/').'-'.Numbers::year($date).'-[A-Z0-9]{4}-\d{4,}$/', $number);
    }
}
