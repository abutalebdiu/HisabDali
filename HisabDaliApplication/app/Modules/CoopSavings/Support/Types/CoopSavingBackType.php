<?php

namespace App\Modules\CoopSavings\Support\Types;

use App\Modules\CoopSavings\Support\Savings;

/** GW · coop_saving_back (coop_saving_back.v1, M49.02): savings paid back to a member: Dr 2200 the member / Cr cash, bank or wallet. Added by hand (batch 30). */
final class CoopSavingBackType extends CoopSavingType
{
    public function key(): string
    {
        return 'coop_saving_back';
    }

    protected function sides(): array
    {
        return [Savings::ACCOUNT => 'debit'];
    }

    protected function moneySide(): string
    {
        return 'credit';
    }
}
