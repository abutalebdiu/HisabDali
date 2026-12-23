<?php

namespace App\Modules\SalonPackages\Support\Types;

/** PV · salon_package_use (salon_package_use.v1): uses of packages on a bill: Dr 2160 / Cr 1100, so the sale of the same bill is paid by it. Written and undone only with the bill. meta.allocations names the sale it closes, as in a collection. Added by hand (batch 26). */
final class SalonPackageUseType extends SalonPlanType
{
    public function key(): string
    {
        return 'salon_package_use';
    }

    protected function accounts(): array
    {
        return [self::OWED => 'debit'];
    }

    protected function moneySide(): ?string
    {
        return null;
    }

    protected function dueSide(): ?string
    {
        return 'credit';
    }
}
