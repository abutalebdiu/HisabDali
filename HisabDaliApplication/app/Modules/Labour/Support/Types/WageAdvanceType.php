<?php

namespace App\Modules\Labour\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;

/** WA · wage_advance (wage_advance.v1, M07.03): money given to a worker before the work: Dr 1110 (the worker) / Cr cash, bank or wallet. No crop on it: the work brings its cost itself (FR-M07.03-13). Added by hand (batch 50). */
final class WageAdvanceType extends AdvanceMoneyType
{
    public function key(): string
    {
        return 'wage_advance';
    }

    protected function rows(Voucher $voucher, VoucherLine $money): array
    {
        return [$this->advanceRow($voucher, 'debit', (int) $money->amount_paisa), $this->moneyRow($money, 'credit')];
    }
}
