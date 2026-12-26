<?php

namespace App\Modules\SetOffs\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * KT · party_set_off (party_set_off.v1, M57.06 and M13.05): what a person owes
 * for goods sold to them is set off against what the business owes the same
 * person. No money moves.
 *
 *   Dr 2010 (person)                       goods bought on credit (payment line)
 *   Dr 2110 (person, operation of the dadon)   dadon taken from them (payment line)
 *   Cr 1100 (person)                       the sum of both (account line)
 *
 * The payment line on the account of the dadon is what Loans::paidTowardPlan()
 * and InstalmentBook count. Only SetOffs writes it, which knows what is owed.
 * [To confirm with the accountant, G4.] Added by hand (batch 35).
 */
final class PartySetOffType extends BaseVoucherType
{
    /** What the person owes. */
    public const OWED = '1100';

    /** What the business owes the person: goods, dadon. */
    public const OWES = ['2010', '2110'];

    public function key(): string
    {
        return 'party_set_off';
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.set_off';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 20]]);
        $this->requirePositive($lines);

        if ($voucher->party_id === null) {
            throw new VoucherException('party_required', __('set_offs.errors.party'), ['field' => 'party_id']);
        }

        $from = $lines->firstWhere('line_kind', VoucherLine::ACCOUNT);

        if ($this->account($voucher, $from->account_id)->code !== self::OWED) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        $sum = 0;

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $code = $this->account($voucher, $line->account_id)->code;

            if (! in_array($code, self::OWES, true) || ($code === '2110') !== ($line->operation_id !== null)) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
            }

            $sum += (int) $line->amount_paisa;
        }

        if ($sum !== (int) $from->amount_paisa) {
            throw new VoucherException('total_mismatch', __('set_offs.errors.total'));
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $from = $lines->firstWhere('line_kind', VoucherLine::ACCOUNT);

        return [
            ...$this->ofKind($lines, VoucherLine::PAYMENT)->map(fn (VoucherLine $l) => ['account' => $l->account_id, 'debit' => (int) $l->amount_paisa, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => $l->operation_id])->values()->all(),
            ['account' => $from->account_id, 'credit' => (int) $from->amount_paisa, 'party_id' => $voucher->party_id, 'asset_id' => null, 'operation_id' => null],
        ];
    }
}
