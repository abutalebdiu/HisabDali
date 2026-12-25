<?php

namespace App\Modules\RentMoney\Support\Types;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/** BF · rent_advance_back (rent_advance_back.v1, M55.05): the advance is given back: Dr 2140 (tenant, unit) / Cr cash, bank or wallet. Added by hand (batch 34). */
final class RentAdvanceBackType extends RentType
{
    public function key(): string
    {
        return 'rent_advance_back';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireMoney($voucher, $lines);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $paisa = (int) $lines->first()->amount_paisa;

        return [
            $this->own($voucher, self::ADVANCE, 'debit', $paisa),
            $this->money($lines->first()->account_id, 'credit', $paisa),
        ];
    }
}
