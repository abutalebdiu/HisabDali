<?php

namespace App\Modules\PettyCash\Support;

use App\Models\Voucher;
use App\Modules\PettyCash\Models\PettyCashBox;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\VoucherWatcher;
use Illuminate\Support\Facades\DB;

/** M13.17 After every voucher that moved money, written or taken back on whatever page: is a small cash box low now (BR-M13.17-03)? Looked at after the commit, so it can stop nothing. Added by hand (batch 50). */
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
        $boxes = PettyCashBox::withoutGlobalScope('business')->where('business_id', $voucher->business_id)
            ->whereIn('account_id', DB::table('ledger_lines')->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')->where('ledger_entries.voucher_id', $voucher->getKey())->select('ledger_lines.account_id'))->pluck('id');

        $boxes->isEmpty() || DB::afterCommit(fn () => rescue(fn () => PettyCashBox::withoutGlobalScope('business')->with('account')->whereKey($boxes->all())->get()
            ->each(fn (PettyCashBox $box) => PettyBoxes::checkAlert($box))));
    }
}
