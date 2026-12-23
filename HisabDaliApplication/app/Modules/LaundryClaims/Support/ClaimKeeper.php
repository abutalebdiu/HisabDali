<?php

namespace App\Modules\LaundryClaims\Support;

use App\Models\Voucher;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\LaundryClaims\Models\LaundryClaimPayment;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M43.05 A payment for clothes, or the return that let the washing off, that is reversed from whatever page: the claim says so. Added by hand (batch 27). */
final class ClaimKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        self::claim($voucher);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (($claim = self::claim($voucher)) !== null) {
            $voucher->voucher_type === 'sale_return' ? Claims::returnUndone($claim) : Claims::follow($claim);
        }
    }

    private static function claim(Voucher $voucher): ?LaundryClaim
    {
        $query = LaundryClaim::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->lockForUpdate();

        return match ($voucher->voucher_type) {
            'laundry_claim' => $query->whereIn('id', LaundryClaimPayment::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->select('claim_id'))->first(),
            'sale_return' => $query->where('letoff_voucher_id', $voucher->getKey())->first(),
            default => null,
        };
    }
}
