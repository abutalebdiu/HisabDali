<?php

namespace App\Modules\FreeMoney\Support;

use App\Models\Voucher;
use App\Modules\FreeMoney\Models\FreeWithdrawal;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M47.03 Any voucher that moved money of a wallet and is taken back, from
 * whatever page: also those of invoices and receipts (M47.02). Refused in
 * words while money that left later needs what came with it. Added by hand
 * (batch 29).
 */
final class WalletKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (str_starts_with((string) $voucher->voucher_type, 'free_')) {
            Wallets::undo($voucher);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'free_withdraw') {
            FreeWithdrawal::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->update(['state' => FreeWithdrawal::CANCELLED, 'updated_at' => now()]);
        }
    }
}
