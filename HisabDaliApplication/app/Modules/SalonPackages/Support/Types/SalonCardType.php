<?php

namespace App\Modules\SalonPackages\Support\Types;

/** MF · salon_card (salon_card.v1): a membership card sold or renewed: Dr money and what is not paid yet (1100) / Cr 4958, income at once. Added by hand (batch 26). */
final class SalonCardType extends SalonPlanType
{
    public function key(): string
    {
        return 'salon_card';
    }

    protected function accounts(): array
    {
        return [self::FEES => 'credit'];
    }

    protected function moneySide(): ?string
    {
        return 'debit';
    }

    protected function dueSide(): ?string
    {
        return 'debit';
    }
}
