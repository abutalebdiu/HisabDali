<?php

namespace App\Modules\RentMoney\Support\Types;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/** BG · rent_back (rent_back.v1, M55.05): money paid ahead or too much is given back: Dr 1100 (tenant, unit) / Cr cash, bank or wallet. Added by hand (batch 34). */
final class RentBackType extends RentType
{
    public function key(): string
    {
        return 'rent_back';
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireMoney($voucher, $lines);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $paisa = (int) $lines->first()->amount_paisa;

        return [
            $this->own($voucher, self::DUE, 'debit', $paisa),
            $this->money($lines->first()->account_id, 'credit', $paisa),
        ];
    }
}
