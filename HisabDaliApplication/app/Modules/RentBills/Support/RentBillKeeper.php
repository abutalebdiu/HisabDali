<?php

namespace App\Modules\RentBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M55.03 The voucher of a bill taken back, from whatever page: the bill is
 * undone with it, so the month can be billed again, and its readings and
 * repairs are free for the next one. Added by hand (batch 34).
 */
final class RentBillKeeper implements VoucherKeeper
{
    private static bool $again = false;

    /** RentBills::change() puts another voucher in the place at once. */
    public static function again(callable $do): mixed
    {
        self::$again = true;

        try {
            return $do();
        } finally {
            self::$again = false;
        }
    }

    public static function beforeReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'rent_bill' && RentSettings::lock(Business::query()->findOrFail($voucher->business_id));
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (self::$again || $voucher->voucher_type !== 'rent_bill') {
            return;
        }

        foreach (RentBill::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('voucher_id', $voucher->getKey())->live()->lockForUpdate()->get() as $bill) {
            $bill->forceFill(['undone_at' => now(), 'readings' => null])->save();
            class_exists(Repairs::class) && Repairs::freed((string) $bill->getKey());
        }
    }
}
