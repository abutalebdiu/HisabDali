<?php

namespace App\Modules\RentMoney\Support\Types;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/** BT · rent_start (rent_start.v1, M55.03, M55.05): what stood between a tenant and the landlord before HisabDali: the advance held (Dr 3030 / Cr 2140) and rent owed (Dr 1100 / Cr 3030), so neither is counted as income of now. Added by hand (batch 34). */
final class RentStartType extends RentType
{
    public function key(): string
    {
        return 'rent_start';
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
        $this->requireLines($voucher, $lines, [self::ADVANCE, self::DUE], 2);
    }

    public function ledgerLines(Voucher $voucher, Collection $lines): array
    {
        $rows = [];

        foreach ($lines as $line) {
            $held = (string) $this->account($voucher, $line->account_id)->code === self::ADVANCE;
            $rows[] = $this->own($voucher, (string) $line->account_id, $held ? 'credit' : 'debit', (int) $line->amount_paisa);
            $rows[] = $this->money(self::BEFORE, $held ? 'debit' : 'credit', (int) $line->amount_paisa);
        }

        return $rows;
    }
}
