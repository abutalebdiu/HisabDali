<?php

namespace App\Modules\RentMoney\Support\Types;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/** BA · rent_advance (rent_advance.v1, M55.05): the advance is taken: Dr cash, bank or wallet / Cr 2140 (tenant, unit). A debt to be given back, not income. Added by hand (batch 34). */
final class RentAdvanceType extends RentType
{
    public function key(): string
    {
        return 'rent_advance';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireMoney($voucher, $lines);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $paisa = (int) $lines->first()->amount_paisa;

        return [
            $this->money($lines->first()->account_id, 'debit', $paisa),
            $this->own($voucher, self::ADVANCE, 'credit', $paisa),
        ];
    }
}
