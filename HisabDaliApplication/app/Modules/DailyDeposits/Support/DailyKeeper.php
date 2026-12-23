<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyLetOff;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M38 Vouchers of the daily deposit that are reversed, from whatever page:
 * a due of which part was let off or given up stays until that is taken
 * back (else the driver would stand as paid ahead), and the reversal of an
 * entry of a past day is in the audit log with its day (M38.05). Added by
 * hand (batch 22).
 */
final class DailyKeeper implements VoucherKeeper
{
    private const TYPES = ['daily_due', 'daily_deposit', 'daily_waiver', 'daily_write_off'];

    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'daily_due') {
            return;
        }

        $days = DailyDay::query()->withoutGlobalScope('business')->where('due_voucher_id', $voucher->getKey())->select('id');

        if (DailyLetOff::query()->withoutGlobalScope('business')->whereIn('daily_deposit_day_id', $days)->live()->exists()) {
            throw new VoucherException('let_off_first', __('daily_arrears.errors.let_off_first'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (in_array($voucher->voucher_type, self::TYPES, true) && ($business = Business::query()->find($voucher->business_id)) !== null) {
            Backdated::log($business, $voucher, $voucher->voucher_type, 'reversed', $voucher->voucher_date->toDateString(), $voucher->reversal_reason);
        }
    }
}
