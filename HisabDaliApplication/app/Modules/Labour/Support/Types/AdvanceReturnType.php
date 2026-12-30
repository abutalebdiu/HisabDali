<?php

namespace App\Modules\Labour\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;

/** AR · advance_return (advance_return.v1, M07.03): a worker gives money of his advance back: Dr cash, bank or wallet / Cr 1110 (the worker). Added by hand (batch 50). */
final class AdvanceReturnType extends AdvanceMoneyType
{
    public function key(): string
    {
        return 'advance_return';
    }

    protected function rows(Voucher $voucher, VoucherLine $money): array
    {
        return [$this->moneyRow($money, 'debit'), $this->advanceRow($voucher, 'credit', (int) $money->amount_paisa)];
    }
}
