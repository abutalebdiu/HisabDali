<?php

namespace App\Modules\RentMoney\Support\Types;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/** BS · rent_set_off (rent_set_off.v1, M55.05): rent and bills are taken from the advance: Dr 2140 / Cr 1100 (both tenant, unit). The line stands on 2140. Added by hand (batch 34). */
final class RentSetOffType extends RentType
{
    public function key(): string
    {
        return 'rent_set_off';
    }

    public function paidOf(Voucher $voucher, Collection $lines): int
    {
        return 0;
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireLines($voucher, $lines, [self::ADVANCE]);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $paisa = (int) $lines->first()->amount_paisa;

        return [
            $this->own($voucher, self::ADVANCE, 'debit', $paisa),
            $this->own($voucher, self::DUE, 'credit', $paisa),
        ];
    }
}
