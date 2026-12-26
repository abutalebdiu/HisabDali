<?php

namespace App\Modules\Serials\Support;

use App\Modules\Vouchers\Support\VoucherException;

/**
 * Something about an IMEI or serial that is refused: a VoucherException (so
 * every page that writes a voucher shows it) with the words of lang
 * serials.errors.<reason>; codeKey is serial_<reason>. Added by hand (batch 38).
 */
final class SerialRefusal
{
    /** @param array<string, mixed> $values */
    public static function of(string $reason, array $values = [], string $field = 'numbers'): VoucherException
    {
        return new VoucherException('serial_'.$reason, (string) __('serials.errors.'.$reason, $values), ['field' => $field]);
    }
}
