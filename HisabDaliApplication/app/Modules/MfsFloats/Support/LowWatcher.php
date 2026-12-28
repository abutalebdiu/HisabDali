<?php

namespace App\Modules\MfsFloats\Support;

use App\Models\Voucher;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\VoucherWatcher;
use Illuminate\Support\Facades\DB;

/** M65.05 After every voucher of an agent, written or taken back on whatever page: is a float or the drawer low now? Looked at after the commit, so it can stop nothing. Added by hand (batch 39). */
final class LowWatcher implements VoucherKeeper, VoucherWatcher
{
    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        $voucher->journal_entry_id !== null && self::look($voucher);
    }

    public static function beforeReverse(Voucher $voucher): void {}

    public static function afterReverse(Voucher $voucher): void
    {
        self::look($voucher);
    }

    private static function look(Voucher $voucher): void
    {
        $id = (string) $voucher->business_id;

        LowNews::watched($id) && DB::afterCommit(fn () => rescue(fn () => LowNews::look($id)));
    }
}
