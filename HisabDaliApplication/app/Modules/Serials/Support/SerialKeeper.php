<?php

namespace App\Modules\Serials\Support;

use App\Models\Voucher;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Warranties\Support\Warranties;

/**
 * M63.01, M63.02 A purchase, sale or return with numbers is taken back, from
 * whatever page: its pieces are where they were, its warranties follow. A
 * piece that went on since (sold, sent back) stops it. Added by hand (batch 38).
 */
final class SerialKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        in_array($voucher->voucher_type, SerialWatcher::TYPES, true) && SerialBook::mayUndo($voucher);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, SerialWatcher::TYPES, true)) {
            return;
        }

        SerialBook::undone($voucher);
        $sale = match ($voucher->voucher_type) {
            'sale' => $voucher,
            'sale_return' => $voucher->ref_voucher_id === null ? null : Voucher::query()->withoutGlobalScope('business')->find($voucher->ref_voucher_id),
            default => null,
        };
        $sale === null || Warranties::follow($sale);
    }
}
