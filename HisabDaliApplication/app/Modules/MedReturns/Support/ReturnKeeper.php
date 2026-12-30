<?php

namespace App\Modules\MedReturns\Support;

use App\Models\Voucher;
use App\Modules\MedReturns\Models\MedReturn;
use App\Modules\MedReturns\Models\MedReturnAnswer;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M83.04 A paper of medicine given back, or what the company said to it, is
 * taken back from whatever page: the paper only when no answer stands any
 * more. Both rows say by their voucher whether they stand, so nothing else has
 * to be put right. Added by hand (batch 46).
 */
final class ReturnKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, ['med_return', 'med_return_end'], true)) {
            return;
        }

        $paper = MedReturn::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)
            ->when($voucher->voucher_type === 'med_return', fn ($q) => $q->where('voucher_id', $voucher->getKey()), fn ($q) => $q->whereIn('id', MedReturnAnswer::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->select('med_return_id')))
            ->lockForUpdate()->first();

        if ($paper !== null && $voucher->voucher_type === 'med_return' && $paper->answers()->whereHas('voucher', fn ($q) => $q->withoutGlobalScope('business')->where('status', Voucher::POSTED))->exists()) {
            throw new VoucherException('answer_first', __('med_returns.errors.answer_first'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void {}
}
