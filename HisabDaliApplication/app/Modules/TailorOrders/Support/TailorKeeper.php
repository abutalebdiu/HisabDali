<?php

namespace App\Modules\TailorOrders\Support;

use App\Models\Voucher;
use App\Modules\TailorOrders\Models\TailorBill;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Str;

/**
 * M62.03 A paper of a tailor's order is taken back, from whatever page: the
 * bill of a delivery (its pieces are here again), the sale of the cloth, money
 * that was given back or kept (it stands for the customer again). Money that
 * went back to the customer already cannot be taken off a second time. Added
 * by hand (batch 37).
 */
final class TailorKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'collection' && self::orderId($voucher) !== null
            // As it is now, not as the page read it: somebody may have given the money back since.
            && collect((array) Voucher::query()->withoutGlobalScope('business')->lockForUpdate()->find($voucher->getKey())?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['tailor_done']))) {
            throw new VoucherException('tailor_given_back', __('tailor_orders.errors.given_back'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->party_id === null || ! in_array($voucher->voucher_type, ['sale', 'sale_return', 'advance_back', 'income'], true)) {
            return;
        }

        if ($voucher->voucher_type === 'sale') {
            $bill = TailorBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', TailorBill::OPEN)->first();

            if ($bill !== null) {
                OrderMoney::undone($bill);
            } elseif (($order = TailorOrder::query()->withoutGlobalScope('business')->where('cloth_voucher_id', $voucher->getKey())->first()) !== null) {
                OrderMoney::settle(Orders::lock($order));
            }

            return;
        }

        if (in_array($voucher->voucher_type, ['advance_back', 'income'], true)) {
            self::free($voucher);
        }
    }

    /** Money that was set against this paper is free again. */
    private static function free(Voucher $voucher): void
    {
        $paid = Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('party_id', $voucher->party_id)->where('voucher_type', 'collection')->where('status', Voucher::POSTED)
            ->whereRaw("meta->>'tailor_order_id' IS NOT NULL")->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => (string) $voucher->getKey()]])])->orderBy('id')->lockForUpdate()->get();

        foreach ($paid as $row) {
            $meta = (array) $row->meta;
            $meta['allocations'] = array_values(array_filter((array) $meta['allocations'], fn ($a) => (string) ($a['voucher_id'] ?? '') !== (string) $voucher->getKey()));
            $row->forceFill(['meta' => $meta])->save();
        }
    }

    private static function orderId(Voucher $voucher): ?string
    {
        $id = $voucher->metaValue('tailor_order_id');

        return Str::isUuid($id) ? (string) $id : null;
    }
}
