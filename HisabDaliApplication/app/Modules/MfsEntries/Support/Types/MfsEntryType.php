<?php

namespace App\Modules\MfsEntries\Support\Types;

use Illuminate\Support\Collection;

/** AE · mfs_entry (mfs_entry.v1, M65): cash in: Dr cash / Cr float; cash out: Dr float / Cr cash; recharge sold: Dr cash / Cr recharge balance; commission that comes at once: Dr the float / Cr 4994. Added by hand (batch 39). */
final class MfsEntryType extends MfsVoucher
{
    public function key(): string
    {
        return 'mfs_entry';
    }

    public function auditPrefix(): string
    {
        return 'commerce.mfs_agent.entry.'.$this->key();
    }

    protected function fits(Collection $lines, int $commission, int $total): bool
    {
        return $commission < $total;
    }
}
