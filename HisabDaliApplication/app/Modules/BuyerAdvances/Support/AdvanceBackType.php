<?php

namespace App\Modules\BuyerAdvances\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * KF · advance_back (advance_back.v1, M59.04): money of a buyer that stood as
 * an advance (paid with a collection, so 1100 stands below zero for them)
 * goes back to the buyer.
 *
 *   Dr 1100 (buyer)       the sum (account line)
 *   Cr payment account    the money that went out (payment line)
 *
 * Only BuyerAdvances writes it, which knows what of the advance is left.
 * [To confirm with the accountant, G4.] Added by hand (batch 36).
 */
final class AdvanceBackType extends BaseVoucherType
{
    public const DUE = '1100';

    public function key(): string
    {
        return 'advance_back';
    }

    public function auditPrefix(): string
    {
        return 'core.sales.advance_back';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null) {
            throw new VoucherException('party_required', __('buyer_advances.errors.party'), ['field' => 'party_id']);
        }

        [$of, $money] = [$lines->firstWhere('line_kind', VoucherLine::ACCOUNT), $lines->firstWhere('line_kind', VoucherLine::PAYMENT)];

        if ($this->account($voucher, $of->account_id)->code !== self::DUE) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
        if ((int) $of->amount_paisa !== (int) $money->amount_paisa) {
            throw new VoucherException('total_mismatch', __('buyer_advances.errors.total'));
        }

        $this->paymentAccount($voucher, $money->account_id);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        [$of, $money] = [$lines->firstWhere('line_kind', VoucherLine::ACCOUNT), $lines->firstWhere('line_kind', VoucherLine::PAYMENT)];

        return [
            ['account' => $of->account_id, 'debit' => (int) $of->amount_paisa, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
            ['account' => $money->account_id, 'credit' => (int) $money->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
        ];
    }
}
