<?php

namespace App\Modules\BrickCosts\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * BX · brick_use (brick_use.v1, M72.02): coal, wood or anything else out of
 * the own stock burnt or used in the kiln. Stock and books move as in
 * input_use (M06.03): each line consume_out at the moving average; Dr 5951 or
 * another heading (meta expense_code) with the operation of the season / Cr
 * the stock account of the item. Made and taken back only through BrickCosts.
 * [To confirm with the accountant, G4.] Added by hand (batch 42).
 */
final class BrickUseType extends InputUseType
{
    public function key(): string
    {
        return 'brick_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.brick_use') ?? 'BX');
    }

    public function auditPrefix(): string
    {
        return 'commerce.brick.cost.use';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.brick_use', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 200]]);

        if (! $voucher->operation_id) {
            throw new VoucherException('operation_required', __('brick_costs.errors.no_operation'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('brick_costs.errors.stock_line'));
            }
        }
    }
}
