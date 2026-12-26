<?php

namespace App\Modules\SackAdvances\Support;

use App\Models\Voucher;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Facades\Auth;

/**
 * M61.04 A voucher of a lender's money taken back, from whatever page: money
 * that came may not be taken back when it was passed on already, else more
 * would have gone out than came; and the step of the advance goes with its
 * voucher. Added by hand (batch 37).
 */
final class LenderKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'lender_money') {
            return;
        }

        LenderMoney::lock((string) $voucher->party_id);

        if ($voucher->metaValue('way') === 'in' && $voucher->fresh()?->isPosted() && (LenderMoney::held((string) $voucher->business_id, (string) $voucher->party_id) < (int) $voucher->total_paisa || ! SackAdvances::stillHere($voucher))) {
            throw new VoucherException('lender_money_gone', __('sack_advances.errors.gone'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type !== 'lender_money' || SackAdvances::voucherGone((string) $voucher->getKey(), Auth::id() === null ? null : (string) Auth::id());
    }
}
