<?php

namespace App\Modules\SchoolOrders\Support;

use App\Models\Voucher;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M66.03 Money of a school that went back to it: the paper it came with cannot be taken back while that stands, and when the "given back" goes away the money is free again. Added by hand (batch 41). */
final class SchoolKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'collection' || $voucher->party_id === null) {
            return;
        }

        // As it is now, not as the page read it.
        $now = Voucher::query()->withoutGlobalScope('business')->lockForUpdate()->find($voucher->getKey());

        if (collect((array) $now?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['school_done']))) {
            throw new VoucherException('school_given_back', __('school_orders.errors.given_back'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'advance_back' && $voucher->metaValue('school_id') !== null && SchoolMoney::returned($voucher);
    }
}
