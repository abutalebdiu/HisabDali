<?php

namespace App\Modules\Vouchers\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\BaseVoucherType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherSettings;
use Illuminate\Support\Collection;

/**
 * M13.08 Transfer between two of the business's own payment accounts, with
 * an optional charge (SRS R1 Part 4b FR-M13.08-12, -13, BR-M13.08-06).
 * SRS type "transfer"; this build's key is account_transfer, prefix TR.
 *
 * Lines: one account line (the receiving account), one payment line (the
 * sending account), both the amount; at most one charge line on 5220 with
 * paid_from_account_id. No party, no due.
 *
 * Posting "account_transfer.v1": Dr receiving / Cr sending, the amount;
 * Dr 5220 / Cr paid_from, the charge.
 */
class AccountTransferType extends BaseVoucherType
{
    public function key(): string
    {
        return 'account_transfer';
    }

    public function auditPrefix(): string
    {
        return 'core.ledger.transfer';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [1, 1], VoucherLine::CHARGE => [0, 1]]);
        $this->requirePositive($lines);

        if ($voucher->party_id !== null || $lines->contains(fn ($l) => $l->party_id !== null)) {
            throw new VoucherException('party_not_allowed', __('vouchers.errors.party_not_allowed'));
        }

        $to = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $from = $this->ofKind($lines, VoucherLine::PAYMENT)->first();

        $this->paymentAccount($voucher, $to->account_id);
        $this->paymentAccount($voucher, $from->account_id);

        if ($to->account_id === $from->account_id) {
            throw new VoucherException('same_account', __('transfers.errors.same_account'), ['field' => 'to_account_id']);
        }

        if ((int) $to->amount_paisa !== (int) $from->amount_paisa) {
            throw new VoucherException('amounts_differ', __('vouchers.errors.amounts_differ'));
        }

        foreach ($this->ofKind($lines, VoucherLine::CHARGE) as $charge) {
            $account = $this->account($voucher, $charge->account_id);

            if ($account->code !== VoucherSettings::account('charges')) {
                throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'), ['field' => 'charge_amount']);
            }

            $this->paymentAccount($voucher, $charge->paid_from_account_id);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $to = $this->ofKind($lines, VoucherLine::ACCOUNT)->first();
        $from = $this->ofKind($lines, VoucherLine::PAYMENT)->first();

        return [
            ['account' => $to->account_id, 'debit' => (int) $to->amount_paisa],
            ['account' => $from->account_id, 'credit' => (int) $from->amount_paisa],
            ...$this->chargeRows($lines),
        ];
    }
}
