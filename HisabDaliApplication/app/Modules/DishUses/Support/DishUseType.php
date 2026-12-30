<?php

namespace App\Modules\DishUses\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * RU · dish_use (dish_use.v1, M82.03): raw material out of the own stock for
 * food that was sold, by the recipe, or for food that was thrown away. Stock
 * and books move as in input_use (M06.03): each line consume_out at the moving
 * average; Dr 5945 (meta expense_code; 5230 for what was thrown away) / Cr the
 * stock account of the item. [To confirm with the accountant.] Added by hand
 * (batch 46).
 */
final class DishUseType extends InputUseType
{
    public function key(): string
    {
        return 'dish_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.dish_use') ?? 'RU');
    }

    public function auditPrefix(): string
    {
        return 'service.restaurant.dish.use';
    }

    /** What food costs is a secret of the house: no sum in the audit log. */
    public function auditsSum(): bool
    {
        return false;
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.dish_use', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 200]]);

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('dish_uses.errors.stock_line'));
            }
        }
    }
}
