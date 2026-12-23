<?php

namespace App\Modules\Rentals\Support\Types;

use App\Models\Voucher;
use App\Modules\Rentals\Support\RentalMoney;
use Illuminate\Support\Collection;

/** RM · rental_refund (rental_refund.v1, M39.03): rent that was paid too much, or an advance after calling off, goes back. Dr 1100 (customer, rental) / Cr payment account. [To confirm with the accountant, G4.] Added by hand (batch 24). */
final class RentalRefundType extends RentalType
{
    public function key(): string
    {
        return 'rental_refund';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->onePayment($voucher, $lines);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $amount = (int) $lines->first()->amount_paisa;

        return [
            $this->customerRow($voucher, RentalMoney::DUE, 'debit', $amount),
            $this->moneyRow($lines->first()->account_id, 'credit', $amount),
        ];
    }
}
