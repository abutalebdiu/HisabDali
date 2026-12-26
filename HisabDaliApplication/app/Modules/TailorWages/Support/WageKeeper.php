<?php

namespace App\Modules\TailorWages\Support;

use App\Models\Voucher;
use App\Modules\TailorWages\Models\TailorWagePayment;
use App\Modules\TailorWages\Models\TailorWageRun;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M62.04 A voucher of the wages is taken back, from whatever page: the pieces of a reckoning are free again; a payment follows its voucher by itself. Added by hand (batch 38). */
final class WageKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        in_array($voucher->voucher_type, WageBook::TYPES, true) && WageBook::lock((string) $voucher->business_id);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'tailor_wage' && ($run = self::run($voucher)) !== null && $run->stands()) {
            Reckon::free($run);
        }
    }

    /** Whose voucher is it? For the page of a voucher. */
    public static function partyId(Voucher $voucher): ?string
    {
        $row = match ($voucher->voucher_type) {
            'tailor_wage' => self::run($voucher),
            'tailor_wage_pay' => TailorWagePayment::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first(),
            default => null,
        };

        return $row === null ? null : (string) $row->party_id;
    }

    private static function run(Voucher $voucher): ?TailorWageRun
    {
        return TailorWageRun::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
    }
}
