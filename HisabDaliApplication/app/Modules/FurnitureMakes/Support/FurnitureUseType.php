<?php

namespace App\Modules\FurnitureMakes\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * FM · furniture_use (furniture_use.v1, M71.01, M71.02): wood, board,
 * hardware and polish that went into the furniture of one customer's order.
 * Stock and books move as in input_use (M06.03): each line consume_out at the
 * moving average; Dr 5010 cost of goods sold (meta expense_code) with the
 * operation of the order / Cr the stock account of the item. Made and taken
 * back only through FurnitureMakes. [To confirm with the accountant, G4.]
 * Added by hand (batch 42).
 */
final class FurnitureUseType extends InputUseType
{
    public function key(): string
    {
        return 'furniture_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.furniture_use') ?? 'FM');
    }

    public function auditPrefix(): string
    {
        return 'commerce.furniture.make.use';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.furniture_use', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 200]]);

        if (! $voucher->operation_id) {
            throw new VoucherException('operation_required', __('furniture_makes.errors.no_operation'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('furniture_makes.errors.stock_line'));
            }
        }
    }
}
