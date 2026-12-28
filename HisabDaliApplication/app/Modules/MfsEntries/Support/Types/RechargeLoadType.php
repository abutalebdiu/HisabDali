<?php

namespace App\Modules\MfsEntries\Support\Types;

use Illuminate\Support\Collection;

/** AL · recharge_load (recharge_load.v1, M65): recharge balance bought: Dr recharge balance (what came) / Cr cash, bank or float (what was paid) / Cr 4994 (what came on top). Added by hand (batch 39). */
final class RechargeLoadType extends MfsVoucher
{
    public function key(): string
    {
        return 'recharge_load';
    }

    public function auditPrefix(): string
    {
        return 'commerce.mfs_agent.load.'.$this->key();
    }

    protected function fits(Collection $lines, int $commission, int $total): bool
    {
        return $commission < $total;
    }
}
