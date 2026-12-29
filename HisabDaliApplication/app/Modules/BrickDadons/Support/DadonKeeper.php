<?php

namespace App\Modules\BrickDadons\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Loans\Support\Loans;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use Illuminate\Support\Facades\DB;

/** M72.03 A voucher that took money given ahead off wages is taken back, from whatever page: the loans it names are open again; what is owed is read from the ledger and follows by itself. Money given back or let off is looked after by LoanKeeper. Added by hand (batch 42). */
final class DadonKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'brick_dadon_off') {
            WageBook::lock((string) $voucher->business_id, Trades::BRICK);
            Sardars::lock((string) $voucher->business_id);
            DB::table('loans')->whereIn('operation_id', self::operations($voucher))->orderBy('id')->lockForUpdate()->get(['id']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'brick_dadon_off') {
            array_map(fn (string $op) => Loans::refreshForOperation($op), self::operations($voucher));
        }
    }

    /** @return list<string> the operations of its loans */
    private static function operations(Voucher $voucher): array
    {
        return VoucherLine::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereNotNull('operation_id')->distinct()->pluck('operation_id')->map(fn ($id) => (string) $id)->all();
    }
}
