<?php

namespace App\Modules\StaffFunds\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use Illuminate\Support\Collection;

/** FO · staff_fund_out (staff_fund_out.v1, M79.10): money of the provident fund goes to the fund's own bank account: Dr 2175 (each member) / Cr cash, bank or wallet. Not a payment to a person. Added by hand (batch 26). */
final class StaffFundOutType extends FundType
{
    public function key(): string
    {
        return 'staff_fund_out';
    }

    protected function fund(): string
    {
        return 'pf';
    }

    protected function pays(): bool
    {
        return true;
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $paid = $this->ofKind($lines, VoucherLine::PAYMENT)->first();

        return [...$this->fundRows($lines, 'debit'), ['account' => $paid->account_id, 'credit' => (int) $paid->amount_paisa]];
    }
}
