<?php

namespace App\Modules\ConBills\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ConBills\Support\ConBooks;
use Illuminate\Support\Collection;

/** WB · con_bill (con_bill.v1, M45.05): a running bill the client passed: Dr 1100 what is to come, 1170 kept back, 2190 advance taken off, 5994 other things taken off / Cr 4961. [To confirm with the accountant.] Added by hand (batch 28). */
final class ConBillType extends ConType
{
    public function key(): string
    {
        return 'con_bill';
    }

    protected function accounts(): array
    {
        return [ConBooks::DUE => 'debit', ConBooks::RETENTION => 'debit', ConBooks::ADVANCE => 'debit', ConBooks::OTHER => 'debit', ConBooks::BILLED => 'credit'];
    }

    protected function moneySide(): ?string
    {
        return null;
    }

    /** What is kept back, or was paid ahead, is not to come with this bill. */
    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return (int) $lines->filter(fn (VoucherLine $l) => $l->side === 'debit' && (string) $this->account($voucher, $l->account_id)->code !== ConBooks::DUE)->sum('amount_paisa');
    }
}
