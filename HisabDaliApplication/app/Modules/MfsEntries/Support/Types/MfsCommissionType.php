<?php

namespace App\Modules\MfsEntries\Support\Types;

use Illuminate\Support\Collection;

/** AK · mfs_commission (mfs_commission.v1, M65): commission that came later in one sum: Dr float, cash or bank / Cr 4994. Added by hand (batch 39). */
final class MfsCommissionType extends MfsVoucher
{
    public function key(): string
    {
        return 'mfs_commission';
    }

    public function auditPrefix(): string
    {
        return 'commerce.mfs_agent.commission.'.$this->key();
    }

    protected function fits(Collection $lines, int $commission, int $total): bool
    {
        return $commission === $total;
    }
}
