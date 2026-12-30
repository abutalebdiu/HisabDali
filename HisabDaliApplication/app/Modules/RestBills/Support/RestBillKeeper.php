<?php

namespace App\Modules\RestBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\RestBills\Models\RestBill;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M82.05 A sale that is the bill of an order is taken back, from whatever page (the bill, the sale, the voucher): the order waits for a bill again. The raw material comes back through DishUses. Added by hand (batch 46). */
final class RestBillKeeper implements VoucherKeeper
{
    /** For Sales\Support\SalesService, before it locks the sale: the order first, then the sale and the business, as Bills and a sale return do it, or two people at one table wait for each other. */
    public static function asked(Voucher $voucher): void
    {
        $bill = $voucher->voucher_type !== 'sale' ? null : RestBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first(['id', 'business_id', 'order_id']);

        if ($bill !== null) {
            RestOrder::query()->withoutGlobalScope('business')->whereKey($bill->order_id)->lockForUpdate()->first(['id']);
            Voucher::query()->withoutGlobalScope('business')->whereKey($voucher->getKey())->lockForUpdate()->first(['id']);
            Orders::beforeBooks(Business::query()->findOrFail($bill->business_id));
        }
    }

    public static function beforeReverse(Voucher $voucher): void
    {
        self::asked($voucher);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $bill = $voucher->voucher_type !== 'sale' ? null : RestBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('stands', true)->lockForUpdate()->first();
        $bill === null || Bills::undone($bill);
    }
}
