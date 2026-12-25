<?php

namespace App\Modules\RentMoney\Support\Types;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/** BN · rent_let_off (rent_let_off.v1, M55.03): rent let off, or that will never come: Dr 5950 (unit) / Cr 1100 (tenant, unit). The line stands on 5950. Added by hand (batch 34). */
final class RentLetOffType extends RentType
{
    public function key(): string
    {
        return 'rent_let_off';
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return 0;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireLines($voucher, $lines, [self::LET_OFF]);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $paisa = (int) $lines->first()->amount_paisa;

        return [
            $this->own($voucher, self::LET_OFF, 'debit', $paisa),
            $this->own($voucher, self::DUE, 'credit', $paisa),
        ];
    }
}
