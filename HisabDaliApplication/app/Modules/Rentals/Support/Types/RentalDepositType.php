<?php

namespace App\Modules\Rentals\Support\Types;

use App\Models\Voucher;
use App\Modules\Rentals\Support\RentalMoney;
use Illuminate\Support\Collection;

/** RD · rental_deposit (rental_deposit.v1, M39.03): a security deposit comes in. Dr payment account / Cr 2140 (customer, rental); owed back, never income. [To confirm with the accountant, G4.] Added by hand (batch 24). */
final class RentalDepositType extends RentalType
{
    public function key(): string
    {
        return 'rental_deposit';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->onePayment($voucher, $lines);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            $this->moneyRow($lines->first()->account_id, 'debit', $amount),
            $this->customerRow($voucher, RentalMoney::DEPOSIT, 'credit', $amount),
        ];
    }
}
