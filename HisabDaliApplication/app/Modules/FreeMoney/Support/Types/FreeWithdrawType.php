<?php

namespace App\Modules\FreeMoney\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FreeMoney\Support\WalletBook;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * FW · free_withdraw (free_withdraw.v1, M47.03): money leaves a marketplace
 * or wallet. The account lines are what the money stood at in the books and
 * a gain on the rate: Cr 1190, Cr 4963. The payment lines are where it went:
 * Dr an account of the business (or 1190 of another wallet), 5999 fee of the
 * transfer, 1185 tax the bank took, 5997 lost on the rate. Both sides are
 * the same sum. [To confirm with the accountant.] Added by hand (batch 29).
 */
final class FreeWithdrawType extends BaseVoucherType
{
    public function key(): string
    {
        return 'free_withdraw';
    }

    public function auditPrefix(): string
    {
        return 'service.freelance.free_withdraw';
    }

    /** Foreign earnings and tax are a private matter: the change log does not say how much. */
    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 2], VoucherLine::PAYMENT => [1, 5]]);
        $this->requirePositive($lines);
        $codes = [];

        foreach ($this->ofKind($lines, VoucherLine::ACCOUNT) as $line) {
            $codes[] = $code = (string) $this->account($voucher, $line->account_id)->code;

            if ($line->side !== 'credit' || ! in_array($code, [WalletBook::HELD, WalletBook::GAINED], true)) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            if (! in_array((string) $this->account($voucher, $line->account_id)->code, [WalletBook::HELD, WalletBook::MOVE_FEE, WalletBook::TAX, WalletBook::LOST], true)) {
                $this->paymentAccount($voucher, $line->account_id);
            }
        }

        if (count(array_keys($codes, WalletBook::HELD, true)) !== 1 || (int) $this->ofKind($lines, VoucherLine::ACCOUNT)->sum('amount_paisa') !== (int) $this->ofKind($lines, VoucherLine::PAYMENT)->sum('amount_paisa')) {
            throw new VoucherException('free_money_sides', __('free_money.errors.sides'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return $lines->map(fn (VoucherLine $l) => ['account' => $l->account_id, $l->line_kind === VoucherLine::PAYMENT ? 'debit' : 'credit' => (int) $l->amount_paisa, 'party_id' => null, 'operation_id' => null, 'asset_id' => null, 'description' => $l->description])->values()->all();
    }
}
