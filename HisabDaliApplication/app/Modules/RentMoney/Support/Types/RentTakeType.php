<?php

namespace App\Modules\RentMoney\Support\Types;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/** BK · rent_take (rent_take.v1, M55.03): a tenant pays: Dr cash, bank or wallet / Cr 1100 (tenant, unit). What is paid ahead stands there too, on the other side of zero. Added by hand (batch 34). */
final class RentTakeType extends RentType
{
    public function key(): string
    {
        return 'rent_take';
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
            $this->own($voucher, self::DUE, 'credit', $paisa),
        ];
    }
}
