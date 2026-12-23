<?php

namespace App\Modules\SalonPackages\Support\Types;

/** PB · salon_package_back (salon_package_back.v1): a package given back: Dr 2160 with all that is left in it / Cr money, Cr 1100 what the customer still owed, Cr 4957 what the salon keeps. Added by hand (batch 26). */
final class SalonPackageBackType extends SalonPlanType
{
    public function key(): string
    {
        return 'salon_package_back';
    }

    protected function accounts(): array
    {
        return [self::OWED => 'debit', self::KEPT => 'credit'];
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
