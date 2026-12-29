<?php

namespace App\Modules\DiagBills\Support;

use App\Models\Voucher;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M77.02 Money of a bill is taken back, from whatever page: its row goes with the voucher, so the bill shows what is owed. Added by hand (batch 45). */
final class DiagBillKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, Bills::VOUCHERS, true)) {
            return;
        }

        ChamberSettings::lock((string) $voucher->business_id);

        try {
            ($money = Bills::ofVoucher($voucher)) !== null && Bills::assertMayUndo($money);
        } catch (ChamberException $e) {
            throw new VoucherException($e->reason, $e->userMessage());
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        ($money = Bills::ofVoucher($voucher)) !== null && Bills::undone($money);
    }
}
