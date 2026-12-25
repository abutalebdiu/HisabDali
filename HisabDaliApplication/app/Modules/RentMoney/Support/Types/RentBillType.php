<?php

namespace App\Modules\RentMoney\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use Illuminate\Support\Collection;

/** BR · rent_bill (rent_bill.v1, M55.03, M55.04): the bill of a month: Dr 1100 (tenant, unit), the whole / Cr 4050 rent and 4992 electricity, gas, water, service charge and other lines (unit). Added by hand (batch 34). */
final class RentBillType extends RentType
{
    public function key(): string
    {
        return 'rent_bill';
    }

    public function subtotalMode(): string
    {
        return 'all_lines';
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return 0;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireLines($voucher, $lines, [self::RENT, self::BILLS], 30);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        return [
            $this->own($voucher, self::DUE, 'debit', (int) $lines->sum('amount_paisa')),
            ...$lines->map(fn (VoucherLine $line) => $this->own($voucher, (string) $line->account_id, 'credit', (int) $line->amount_paisa, $line->description))->values()->all(),
        ];
    }
}
