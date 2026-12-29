<?php

namespace App\Modules\DiagReagents\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * DV · diag_reagent (diag_reagent.v1, M77.04): reagents and kits out of the
 * own stock used for tests. Stock and books move as in input_use (M06.03):
 * each line consume_out at the moving average; Dr 5949 (meta expense_code) /
 * Cr the stock account of the item. Never says whose test. Added by hand
 * (batch 45).
 */
final class ReagentUseType extends InputUseType
{
    public function key(): string
    {
        return 'diag_reagent';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.diag_reagent') ?? 'DV');
    }

    public function auditPrefix(): string
    {
        return 'health.diagnostic.reagent.use';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.diag_reagent', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 200]]);

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('diag_reagents.errors.stock_line'));
            }
        }
    }
}
