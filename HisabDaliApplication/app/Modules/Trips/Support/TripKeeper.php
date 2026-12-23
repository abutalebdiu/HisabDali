<?php

namespace App\Modules\Trips\Support;

use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\Trips\Models\TripEntry;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M39.04 A voucher of a trip that is reversed, from whatever page. What a
 * trip shows is read from the voucher, so nothing has to be put right; only
 * the freight of a load stays while part of it is let off, else the
 * reduction would stand for nothing. Added by hand (batch 24).
 */
final class TripKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'trip_freight') {
            return;
        }

        // Nobody writes a reduction in the meantime.
        Operation::query()->withoutGlobalScope('business')->whereKey($voucher->operation_id)->lockForUpdate()->first();
        $load = TripEntry::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->value('load_id');

        if ($load !== null && TripEntry::query()->withoutGlobalScope('business')->where('load_id', $load)->where('kind', TripEntry::REDUCTION)
            ->whereHas('voucher', fn ($v) => $v->where('status', Voucher::POSTED))->exists()) {
            throw new VoucherException('reduction_first', __('trips.errors.reduction_first'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void {}
}
