<?php

namespace App\Modules\SalonPackages\Support\Types;

/** MB · salon_card_back (salon_card_back.v1): money given back for a cancelled card: Dr 4958 / Cr money, Cr 1100 what the customer still owed. Added by hand (batch 26). */
final class SalonCardBackType extends SalonPlanType
{
    public function key(): string
    {
        return 'salon_card_back';
    }

    protected function accounts(): array
    {
        return [self::FEES => 'debit'];
    }

    protected function moneySide(): ?string
    {
        return 'credit';
    }

    protected function dueSide(): ?string
    {
        return 'credit';
    }

    /** The lines on the debit side are the sum of the voucher. */
    public function subtotalMode(): string
    {
        return 'debit_side';
    }
}
