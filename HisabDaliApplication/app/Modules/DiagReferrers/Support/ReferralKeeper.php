<?php

namespace App\Modules\DiagReferrers\Support;

use App\Models\Voucher;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M77.03 The voucher of a referring doctor is taken back, from whatever page: his reckoning or the money given follows it; a reckoning whose money was given stays until the money is back. Added by hand (batch 45). */
final class ReferralKeeper implements VoucherKeeper
{
    private const TYPES = ['referral_fee', 'referral_fee_pay'];

    public static function beforeReverse(Voucher $voucher): void
    {
        if (in_array($voucher->voucher_type, self::TYPES, true)) {
            try {
                Referrals::mayGo($voucher);
            } catch (ReferralException $e) {
                throw new VoucherException($e->reason, $e->userMessage(), ['field' => 'reason']);
            }
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        in_array($voucher->voucher_type, self::TYPES, true) && Referrals::gone($voucher);
    }
}
