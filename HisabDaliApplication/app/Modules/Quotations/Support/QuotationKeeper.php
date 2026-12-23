<?php

namespace App\Modules\Quotations\Support;

use App\Models\Voucher;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLink;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M12.07 A sale that is an invoice of an order and is reversed, from whatever page: the order gets its quantities and its status back, so a new invoice can be made (Quotations::refreshProgress). Added by hand (batch 28). */
final class QuotationKeeper implements VoucherKeeper
{
    /** The order first, as QuotationInvoicer::invoice does: a new invoice made at the same moment waits. */
    public static function beforeReverse(Voucher $voucher): void
    {
        self::order($voucher);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (($order = self::order($voucher)) !== null) {
            Quotations::refreshProgress($order);
        }
    }

    private static function order(Voucher $voucher): ?Quotation
    {
        if ($voucher->voucher_type !== 'sale') {
            return null;
        }
        $id = QuotationLink::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('kind', QuotationLink::INVOICE)->value('quotation_id');

        return $id === null ? null : Quotation::query()->withoutGlobalScope('business')->whereKey($id)->lockForUpdate()->first();
    }
}
