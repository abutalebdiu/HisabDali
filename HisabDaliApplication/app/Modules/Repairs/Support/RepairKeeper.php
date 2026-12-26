<?php

namespace App\Modules\Repairs\Support;

use App\Models\Voucher;
use App\Modules\Repairs\Models\RepairBill;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Str;

/**
 * M63.03 A paper of a repair is taken back, from whatever page: the bill (the
 * thing is here and ready again), or money that was given back or kept (it
 * stands for the customer again). Money that went back to the customer already
 * cannot be taken off a second time. Added by hand (batch 38).
 */
final class RepairKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'collection' && Str::isUuid($voucher->metaValue('repair_ticket_id'))
            // As it is now, not as the page read it: somebody may have given the money back since.
            && collect((array) Voucher::query()->withoutGlobalScope('business')->lockForUpdate()->find($voucher->getKey())?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['repair_done']))) {
            throw new VoucherException('repair_given_back', __('repairs.errors.given_back'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->party_id === null) {
            return;
        }

        if ($voucher->voucher_type === 'sale' && Str::isUuid($voucher->metaValue('repair_ticket_id'))) {
            $bill = RepairBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', RepairBill::OPEN)->first();
            $bill === null || RepairMoney::undone($bill);
        } elseif (in_array($voucher->voucher_type, ['advance_back', 'income'], true)) {
            self::free($voucher);
        }
    }

    /** Money that was set against this paper is free again. */
    private static function free(Voucher $voucher): void
    {
        $paid = Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('party_id', $voucher->party_id)->where('voucher_type', 'collection')->where('status', Voucher::POSTED)
            ->whereRaw("meta->>'repair_ticket_id' IS NOT NULL")->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => (string) $voucher->getKey()]])])->orderBy('id')->lockForUpdate()->get();

        foreach ($paid as $row) {
            $meta = (array) $row->meta;
            $meta['allocations'] = array_values(array_filter((array) $meta['allocations'], fn ($a) => (string) ($a['voucher_id'] ?? '') !== (string) $voucher->getKey()));
            $row->forceFill(['meta' => $meta])->save();
        }
    }
}
