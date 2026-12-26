<?php

namespace App\Modules\ColdRents\Support;

use App\Models\Voucher;
use App\Modules\ColdRents\Models\ColdBill;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M61.03 A sale that is a bill of rent is reversed, from whatever page: its sacks wait for a bill again (Rents::undone). Money paid ahead that went back to the farmer cannot be taken off a second time; when the giving back is reversed it stands for him again. Added by hand (batch 37). */
final class RentKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'collection' && $voucher->metaValue('cold_rent') && collect((array) Voucher::query()->withoutGlobalScope('business')->lockForUpdate()->find($voucher->getKey())?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['given_back']))) {
            throw new VoucherException('cold_given_back', __('cold_lots.errors.given_back'), ['field' => 'reason']);
        }

        self::bill($voucher);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'advance_back' && $voucher->metaValue('cold_rent')) {
            Rents::setFree((string) $voucher->business_id, (string) $voucher->party_id, (string) $voucher->getKey());
        } elseif (($bill = self::bill($voucher)) !== null) {
            Rents::undone($bill);
        }
    }

    private static function bill(Voucher $voucher): ?ColdBill
    {
        return $voucher->voucher_type !== 'sale' ? null : ColdBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereNull('undone_at')->lockForUpdate()->first();
    }
}
