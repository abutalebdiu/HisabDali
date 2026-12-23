<?php

namespace App\Modules\SalonPackages\Support\Types;

/** PE · salon_package_end (salon_package_end.v1): what was not used in time taken as income by a person: Dr 2160 / Cr 4957. Added by hand (batch 26). */
final class SalonPackageEndType extends SalonPlanType
{
    public function key(): string
    {
        return 'salon_package_end';
    }

    protected function accounts(): array
    {
        return [self::OWED => 'debit', self::KEPT => 'credit'];
    }

    protected function moneySide(): ?string
    {
        return null;
    }

    protected function dueSide(): ?string
    {
        return null;
    }

    /** The lines on the debit side are the sum of the voucher. */
    public function subtotalMode(): string
    {
        return 'debit_side';
    }
}
