<?php

namespace App\Modules\FlatCharges\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Flats\Support\Flats;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M50.02 A voucher of a flat taken back, from whatever page. Nothing has to
 * be changed: what is owed and what a receipt shows are read from the vouchers
 * that stand. It only waits for who takes money of the building just now.
 * Added by hand (batch 31).
 */
final class ChargeKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'flat_charge' && Flats::lock(Business::query()->findOrFail($voucher->business_id));
    }

    public static function afterReverse(Voucher $voucher): void {}
}
