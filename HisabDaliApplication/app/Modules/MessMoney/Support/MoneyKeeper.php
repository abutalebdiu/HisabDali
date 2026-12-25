<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M54 A voucher of a mess taken back, from whatever page: the parts of a month
 * go only by opening the month again, and an entry of a closed month waits for
 * that too. Everything else is read from the vouchers that stand. Added by
 * hand (batch 33).
 */
final class MoneyKeeper implements VoucherKeeper
{
    public const TYPES = ['mess_give', 'mess_own_cost', 'mess_back', 'mess_start', 'mess_share'];

    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, self::TYPES, true)) {
            return;
        }

        $business = Business::query()->findOrFail($voucher->business_id);
        Mess::lock($business);

        if ($voucher->voucher_type === 'mess_share') {
            Months::isOpening() || throw new VoucherException('mess_month', __('mess_money.errors.share_stays'));

            return;
        }

        try {
            MessCash::needDay($business, substr((string) $voucher->getRawOriginal('voucher_date'), 0, 10), $voucher->voucher_type);
        } catch (MessException $e) {
            throw new VoucherException('mess_month', $e->getMessage());
        }
    }

    public static function afterReverse(Voucher $voucher): void {}
}
