<?php

namespace App\Modules\HomeSavings\Support;

use App\Models\Voucher;
use App\Modules\HomeSavings\Models\HomeSaving;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M52.03 A saving follows its vouchers, also when one is taken back from the page of vouchers: no saving below nothing, a cashed one runs again, the old last day comes back. Added by hand (batch 32). */
final class SavingKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, Savings::VOUCHERS, true)) {
            return;
        }

        $saving = HomeSaving::query()->withoutGlobalScope('business')->whereKey($voucher->operation_id)->lockForUpdate()->first();
        $in = 0;

        foreach ($voucher->lines()->withoutGlobalScope('business')->with(['account' => fn ($q) => $q->withoutGlobalScope('business')])->get() as $line) {
            $in += $line->account?->code !== Savings::ACCOUNT ? 0 : ($line->side === 'credit' ? -1 : 1) * (int) $line->amount_paisa;
        }

        if ($saving !== null && $in > 0 && Savings::held($saving) < $in) {
            throw new VoucherException('home_saving_order', __('home_savings.errors.order'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        in_array($voucher->voucher_type, Savings::VOUCHERS, true) && Savings::wasUndone($voucher);
    }
}
