<?php

namespace App\Modules\StaffFunds\Support\Types;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/** FI · staff_fund_in (staff_fund_in.v1, M79.10): what comes to the provident fund beside the salary: a balance from before this software (Dr 3030) or interest the business gives (Dr 5986) / Cr 2175 (each member). Added by hand (batch 26). */
final class StaffFundInType extends FundType
{
    public function key(): string
    {
        return 'staff_fund_in';
    }

    protected function fund(): string
    {
        return 'pf';
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return [['account' => ($voucher->meta['why'] ?? '') === 'opening' ? self::code('opening') : self::cost($voucher, 'pf_cost'), 'debit' => (int) $lines->sum('amount_paisa')], ...$this->fundRows($lines, 'credit')];
    }
}
