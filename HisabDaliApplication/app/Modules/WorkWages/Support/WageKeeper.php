<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Voucher;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\WorkWages\Models\WorkWagePayment;
use App\Modules\WorkWages\Models\WorkWageRun;

/** M70.03, M71.03, M72.03 A voucher of the wages is taken back, from whatever page: the work of a reckoning is free again; a payment follows its voucher by itself. Added by hand (batch 42). */
final class WageKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        ($trade = Trades::ofVoucher((string) $voucher->voucher_type)) !== null && WageBook::lock((string) $voucher->business_id, $trade);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (Trades::ofVoucher((string) $voucher->voucher_type) !== null && ($run = self::run($voucher)) !== null && $run->stands()) {
            Reckon::free($run);
        }
    }

    /** Whose voucher is it? For the page of a voucher. */
    public static function partyId(Voucher $voucher): ?string
    {
        $row = self::run($voucher) ?? WorkWagePayment::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();

        return $row === null ? null : (string) $row->party_id;
    }

    private static function run(Voucher $voucher): ?WorkWageRun
    {
        return WorkWageRun::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
    }
}
