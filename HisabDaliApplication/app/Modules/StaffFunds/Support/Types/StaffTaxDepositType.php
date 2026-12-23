<?php

namespace App\Modules\StaffFunds\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use Illuminate\Support\Collection;

/** TX · staff_tax_deposit (staff_tax_deposit.v1, M79.10): tax kept back from salaries is handed to the government: Dr 2170 / Cr cash, bank or wallet. Added by hand (batch 26). */
final class StaffTaxDepositType extends FundType
{
    public function key(): string
    {
        return 'staff_tax_deposit';
    }

    protected function fund(): string
    {
        return 'tax';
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
