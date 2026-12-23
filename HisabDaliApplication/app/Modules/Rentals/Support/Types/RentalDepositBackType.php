<?php

namespace App\Modules\Rentals\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Rentals\Support\RentalMoney;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * RF · rental_deposit_back (rental_deposit_back.v1, M39.03): a security
 * deposit is settled. One account line on 2140 with the whole sum, one
 * payment line with what is handed back; the difference is taken for what
 * the customer owes: Dr 2140 / Cr payment account, Cr 1100 (both with
 * customer and rental but for the money). [To confirm with the accountant,
 * G4.] Added by hand (batch 24).
 */
final class RentalDepositBackType extends RentalType
{
    public function key(): string
    {
        return 'rental_deposit_back';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ACCOUNT => [1, 1], VoucherLine::PAYMENT => [0, 1]]);
        $this->requirePositive($lines);
        $this->ofRental($voucher);

        if ($this->account($voucher, $this->ofKind($lines, VoucherLine::ACCOUNT)->first()->account_id)->code !== RentalMoney::DEPOSIT) {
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
        $rows = [$this->customerRow($voucher, RentalMoney::DEPOSIT, 'debit', $whole)];
        $whole > $cash && $rows[] = $this->customerRow($voucher, RentalMoney::DUE, 'credit', $whole - $cash);
        $cash > 0 && $rows[] = $this->moneyRow($payment->account_id, 'credit', $cash);

        return $rows;
    }
}
