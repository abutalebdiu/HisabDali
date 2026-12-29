<?php

namespace App\Modules\GearHires\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * GF · gear_deposit_back (gear_deposit_back.v1, M68.05): a security
 * deposit is settled. One account line on 2140 with the whole sum, one
 * payment line with what is handed back; the difference is taken for what
 * the customer owes: Dr 2140 / Cr payment account, Cr 1100 (both with
 * customer and hire but for the money). [To confirm with the accountant,
 * G4.] Added by hand (batch 41).
 */
final class GearDepositBackType extends GearHireType
{
    public function key(): string
    {
        return 'gear_deposit_back';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [0, 1]]);
        $this->requirePositive($lines);
        $this->ofHire($voucher);

        if ($this->account($voucher, $this->ofKind($lines, VoucherLine::ACCOUNT)->first()->account_id)->code !== self::DEPOSIT) {
            throw new VoucherException('account_not_allowed', __('vouchers.errors.account_not_allowed'));
        }

        foreach ($this->ofKind($lines, VoucherLine::PAYMENT) as $line) {
            $this->paymentAccount($voucher, $line->account_id);
        }
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $whole = (int) $this->ofKind($lines, VoucherLine::ACCOUNT)->first()->amount_paisa;
        $payment = $this->ofKind($lines, VoucherLine::PAYMENT)->first();
        $cash = (int) ($payment?->amount_paisa ?? 0);
        $rows = [$this->customerRow($voucher, self::DEPOSIT, 'debit', $whole)];
        $whole > $cash && $rows[] = $this->customerRow($voucher, self::DUE, 'credit', $whole - $cash);
        $cash > 0 && $rows[] = $this->moneyRow($payment->account_id, 'credit', $cash);

        return $rows;
    }
}
