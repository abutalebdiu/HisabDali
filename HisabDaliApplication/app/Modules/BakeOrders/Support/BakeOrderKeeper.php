<?php

namespace App\Modules\BakeOrders\Support;

use App\Models\Voucher;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M67.03 A paper of an order for an event is taken back, from whatever page.
 * Money that went back to the customer or was kept cannot be taken off a
 * second time; a "given back" or "kept" that goes away leaves the money with
 * the order again. Bills give their goods back to the order by themselves
 * (Quotations\Support\QuotationKeeper). Added by hand (batch 40).
 */
final class BakeOrderKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        // Also an ordinary collection that paid a bill of an order (batch 42).
        if ($voucher->voucher_type !== 'collection') {
            return;
        }

        // As it is now, not as the page read it: somebody may have given the money back since.
        $now = Voucher::query()->withoutGlobalScope('business')->lockForUpdate()->find($voucher->getKey());

        if (collect((array) $now?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['bake_done']))) {
            throw new VoucherException('bake_given_back', __('bake_orders.errors.given_back'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->party_id === null || ! in_array($voucher->voucher_type, ['advance_back', 'income'], true)) {
            return;
        }

        $paid = Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('party_id', $voucher->party_id)->where('voucher_type', 'collection')->where('status', Voucher::POSTED)
            ->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => (string) $voucher->getKey()]])])->orderBy('id')->lockForUpdate()->get();

        foreach ($paid as $row) {
            $meta = (array) $row->meta;
            $rest = array_values(array_filter((array) $meta['allocations'], fn ($a) => empty($a['bake_done']) || (string) ($a['voucher_id'] ?? '') !== (string) $voucher->getKey()));

            if (count($rest) !== count((array) $meta['allocations'])) {
                $row->forceFill(['meta' => ['allocations' => $rest] + $meta])->save();
            }
        }
    }
}
