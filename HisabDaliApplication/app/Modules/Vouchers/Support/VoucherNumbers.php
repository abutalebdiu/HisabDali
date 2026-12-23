<?php

namespace App\Modules\Vouchers\Support;

use App\Modules\Stock\Support\Numbers;
use App\Support\Numbering\Highest;
use Illuminate\Support\Facades\DB;

/**
 * Voucher numbers PREFIX-YY-DEVICE-NNNN (§3.0.10, FR-M13.12-06):
 * "TR-26-SRV0-0001". YY is the fiscal year of the voucher date (July start,
 * Stock Numbers::year), DEVICE is SRV0 for the web and the server.
 *
 * Stand-in for document_sequences: the business row is locked for update
 * inside the create transaction and the highest sequence of the stem in
 * vouchers (read through an index: Highest, batch 27) is raised by one, so
 * two saves never get the same number; the unique index (business_id,
 * number) stays the last guard.
 */
final class VoucherNumbers
{
    public static function next(string $businessId, string $prefix, string $date, ?string $device = null): string
    {
        $device ??= (string) VoucherSettings::get('web_device_code');
        $tail = '-'.Numbers::year($date).'-'.$device.'-';
        $digits = max(4, (int) VoucherSettings::get('sequence_digits'));

        return DB::transaction(function () use ($businessId, $prefix, $tail, $digits) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();

            return $prefix.$tail.str_pad((string) (Highest::of('vouchers', 'number', $prefix, $tail, $businessId) + 1), $digits, '0', STR_PAD_LEFT);
        });
    }

    /** Does a number given by a phone follow PREFIX-YY-DEVICE-NNNN for this prefix and date (rule number_format)? */
    public static function valid(string $number, string $prefix, string $date): bool
    {
        // A phone that has not heard of a new prefix yet still sends the old one (batch 27).
        $prefixes = implode('|', array_map(fn ($p) => preg_quote($p, '/'), [$prefix, ...Highest::oldPrefixes($prefix)]));

        return (bool) preg_match('/^(?:'.$prefixes.')-'.Numbers::year($date).'-[A-Z0-9]{4}-\d{4,}$/', $number);
    }
}
