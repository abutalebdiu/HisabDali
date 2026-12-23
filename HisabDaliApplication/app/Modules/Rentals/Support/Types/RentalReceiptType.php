<?php

namespace App\Modules\Rentals\Support\Types;

use App\Models\Voucher;
use App\Modules\Rentals\Support\RentalMoney;
use Illuminate\Support\Collection;

/** RC · rental_receipt (rental_receipt.v1, M39.03): rent or an advance comes in. Dr payment account / Cr 1100 (customer, rental); before the bill it stands there as an advance. [To confirm with the accountant, G4.] Added by hand (batch 24). */
final class RentalReceiptType extends RentalType
{
    public function key(): string
    {
        return 'rental_receipt';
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
            $this->customerRow($voucher, RentalMoney::DUE, 'credit', $amount),
        ];
    }
}
