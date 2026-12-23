<?php

namespace App\Modules\StaffFunds\Support\Types;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/** GR · gratuity_set (gratuity_set.v1, M79.10): gratuity set aside: Dr 5987 / Cr 2180 (each employee). No money moves. Added by hand (batch 26). */
final class GratuitySetType extends FundType
{
    public function key(): string
    {
        return 'gratuity_set';
    }

    protected function fund(): string
    {
        return 'gratuity';
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return [['account' => self::cost($voucher, 'gratuity_cost'), 'debit' => (int) $lines->sum('amount_paisa')], ...$this->fundRows($lines, 'credit')];
    }
}
