<?php

namespace App\Modules\FreeMoney\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FreeMoney\Support\WalletBook;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * FX · free_wallet (free_wallet.v1, M47.03): what a wallet held at the start
 * (Dr 1190 / Cr 3030), a fee of the marketplace (Dr 5998, the project on
 * wish / Cr 1190), something bought from it (Dr a heading of expense /
 * Cr 1190), and what a count showed (Dr 1190 / Cr 4963, or Dr 5997 /
 * Cr 1190). Always two lines. [To confirm with the accountant.] Added by
 * hand (batch 29).
 */
final class FreeWalletType extends BaseVoucherType
{
    public function key(): string
    {
        return 'free_wallet';
    }

    public function auditPrefix(): string
    {
        return 'service.freelance.free_wallet';
    }

    public function auditsSum(): bool
    {
        return false;
    }

    public function subtotalMode(): string
    {
        return 'debit_side';
    }

    /** Settled in itself: nothing is left to pay. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->where('side', 'debit')->sum('amount_paisa');
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [2, 2]]);
        $this->requirePositive($lines);
        [$debit, $credit] = [$lines->firstWhere('side', 'debit'), $lines->firstWhere('side', 'credit')];

        if ($debit === null || $credit === null || (int) $debit->amount_paisa !== (int) $credit->amount_paisa) {
            throw new VoucherException('free_money_sides', __('free_money.errors.sides'));
        }

        $to = $this->account($voucher, $debit->account_id);
        $from = (string) $this->account($voucher, $credit->account_id)->code;
        $ok = (string) $to->code === WalletBook::HELD
            ? in_array($from, [WalletBook::OPENING, WalletBook::GAINED], true)
            : $from === WalletBook::HELD && (in_array((string) $to->code, [WalletBook::MARKET_FEE, WalletBook::LOST], true) || ($to->is_category && $to->account_type === 'expense'));

        if (! $ok) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, $l->side => (int) $l->amount_paisa, 'party_id' => null, 'asset_id' => null, 'description' => $l->description,
            'operation_id' => in_array((string) $this->account($voucher, $l->account_id)->code, [WalletBook::HELD, WalletBook::OPENING], true) ? null : ($l->operation_id ?? $voucher->operation_id)])->values()->all();
    }
}
