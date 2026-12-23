<?php

namespace App\Modules\SalonBills\Support;

use App\Models\Voucher;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonPackages\Support\PlanKeeper;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\Vouchers;

/**
 * M42.03 A sale with a salon bill that is reversed, from whatever page or
 * phone, takes the bill with it: what packages paid is undone first, then the
 * bill, its uses and its visit follow. The voucher of the uses alone cannot
 * be reversed. Packages and cards: PlanKeeper. Added by hand (batch 26).
 */
final class SalonBillKeeper implements VoucherKeeper
{
    /** Inside the reversal of a bill. */
    private static bool $inside = false;

    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'salon_package_use' && ! self::$inside) {
            throw new VoucherException('salon_with_bill', __('salon_bills.errors.with_bill'), ['field' => 'reason']);
        }

        if ($voucher->voucher_type === 'sale' && ($bill = self::bill($voucher)) !== null && $bill->packageVoucher?->isPosted()) {
            self::within(fn () => Vouchers::reverse($bill->packageVoucher, (string) __('salon_bills.notes.with_bill', ['number' => $voucher->number], 'bn')));
        }

        PlanKeeper::beforeReverse($voucher);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'sale' && ($bill = self::bill($voucher)) !== null) {
            Bills::undone($bill);
        } elseif ($voucher->voucher_type === 'sale_return') {
            PackageReturns::reversed($voucher);
        }

        PlanKeeper::afterReverse($voucher);
    }

    /** Reverse the voucher of the uses on behalf of its bill or of a return (PackageReturns). */
    public static function within(\Closure $do): void
    {
        self::$inside = true;

        try {
            $do();
        } finally {
            self::$inside = false;
        }
    }

    private static function bill(Voucher $voucher): ?SalonBill
    {
        return SalonBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', SalonBill::OPEN)->lockForUpdate()->first();
    }
}
