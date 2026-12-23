<?php

namespace App\Modules\TravelBookings\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\TravelBookings\Support\Payments;
use Illuminate\Support\Collection;

/** TI · travel_income (travel_income.v1, M44.03): the group left: Dr 2160 what was paid, Dr 1100 what is still owed / Cr 4955 the sum of the booking. [Day and whole price to confirm with the accountant, G4.] Added by hand (batch 27). */
final class TravelIncomeType extends TravelType
{
    public function key(): string
    {
        return 'travel_income';
    }

    protected function accounts(): array
    {
        return [Payments::HELD => 'debit', Payments::DUE => 'debit', Payments::INCOME => 'credit'];
    }

    protected function moneySide(): ?string
    {
        return null;
    }

    /** What was paid before the journey; the rest is due. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->filter(fn (VoucherLine $l) => $l->side === 'debit' && (string) $this->account($voucher, $l->account_id)->code === Payments::HELD)->sum('amount_paisa');
    }
}
