<?php

namespace App\Modules\SalonPackages\Support\Types;

/** PK · salon_package (salon_package.v1): a package sold: Dr money and what is not paid yet (1100) / Cr 2160, owed in services. Not income yet. Added by hand (batch 26). */
final class SalonPackageType extends SalonPlanType
{
    public function key(): string
    {
        return 'salon_package';
    }

    protected function accounts(): array
    {
        return [self::OWED => 'credit'];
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
