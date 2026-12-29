<?php

namespace App\Modules\FactoryBuyers\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\FactoryBuyers\Models\FactoryBuyerMove;
use App\Modules\FactoryBuyers\Models\FactoryBuyerOrder;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M70.05 The bill of a delivery is taken back, from whatever page: what was
 * given over the order goes off the order again. The rest follows by itself:
 * quantities by Quotations\Support\QuotationKeeper (which has locked the order
 * and runs before this one or after, both are right), money by
 * BakeOrders\Support\BakeOrderKeeper. Added by hand (batch 42).
 */
final class BuyerKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void {}

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'sale') {
            return;
        }

        $move = FactoryBuyerMove::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('voucher_id', $voucher->getKey())->whereNotNull('more')->lockForUpdate()->first();

        if ($move === null) {
            return;
        }

        $order = FactoryBuyerOrder::query()->withoutGlobalScope('business')->with('quotation')->findOrFail($move->buyer_order_id);
        Quotations::more(Business::query()->findOrFail($voucher->business_id), $order->quotation, array_map(fn (int $n) => -$n, (array) $move->more), $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
        $move->forceFill(['more' => null])->save();
    }
}
