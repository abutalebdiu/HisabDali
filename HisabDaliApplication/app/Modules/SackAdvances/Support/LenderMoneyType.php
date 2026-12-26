<?php

namespace App\Modules\SackAdvances\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * KL · lender_money (lender_money.v1, M61.04): money of a licensed lender
 * that a cold storage only passes on. meta.way:
 *
 *   'in'    Dr money / Cr 2240 (the lender)    it came from the lender for a farmer, or from a farmer for the lender
 *   'out'   Dr 2240 (the lender) / Cr money    it went to the farmer, or back to the lender
 *
 * Never a loan or an income of the storage, and never more goes out than of
 * this lender's money is there (SackAdvances, the only writer, checks it
 * under a lock). [To confirm with the accountant, G4.] Added by hand (batch 37).
 */
final class LenderMoneyType extends BaseVoucherType
{
    public const HELD = '2240';

    public function key(): string
    {
        return 'lender_money';
    }

    public function auditPrefix(): string
    {
        return 'agri.rice_mill.advance.voucher';
    }

    /** Who borrowed how much is a private matter: the change log keeps no sum. */
    public function auditsSum(): bool
    {
        return false;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        // From the page of an advance only, where the papers of the lender are asked for; not from a phone, and not corrected by itself.
        LenderMoney::writing() || throw new VoucherException('lender_money_by_advance', __('sack_advances.errors.by_advance'));
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null) {
            throw new VoucherException('party_required', __('sack_advances.errors.party'), ['field' => 'party_id']);
        }
        if (! in_array($voucher->metaValue('way'), ['in', 'out'], true)) {
            throw new VoucherException('bad_line', __('sack_advances.errors.way'));
        }

        [$held, $money] = $this->two($lines);

        if ($this->account($voucher, $held->account_id)->code !== self::HELD) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }
        if ((int) $held->amount_paisa !== (int) $money->amount_paisa) {
            throw new VoucherException('total_mismatch', __('sack_advances.errors.total'));
        }

        $this->paymentAccount($voucher, $money->account_id);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        [$held, $money] = $this->two($lines);
        $in = $voucher->metaValue('way') === 'in';

        return [
            ['account' => $held->account_id, $in ? 'credit' : 'debit' => (int) $held->amount_paisa, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
            ['account' => $money->account_id, $in ? 'debit' : 'credit' => (int) $money->amount_paisa, 'party_id' => null, 'asset_id' => null, 'operation_id' => null],
        ];
    }

    /** @return array{0: VoucherLine, 1: VoucherLine} */
    private function two(Collection $lines): array
    {
        return [$lines->firstWhere('line_kind', VoucherLine::ACCOUNT), $lines->firstWhere('line_kind', VoucherLine::PAYMENT)];
    }
}
