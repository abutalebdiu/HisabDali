<?php

namespace App\Modules\GearHires\Support\Types;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/** GE · gear_deposit (gear_deposit.v1, M68.05): a security deposit comes in. Dr payment account / Cr 2140 (customer, hire); owed back, never income. [To confirm with the accountant, G4.] Added by hand (batch 41). */
final class GearDepositType extends GearHireType
{
    public function key(): string
    {
        return 'gear_deposit';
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
            $this->customerRow($voucher, self::DEPOSIT, 'credit', $amount),
        ];
    }
}
