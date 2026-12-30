<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * HU · hatch_use (hatch_use.v1, M85.05): medicine, hormone, feed or other goods out
 * of the own stock for a round of the hatchery or for the brood fish. Stock
 * and books move as in input_use (M06.03): each line consume_out at the moving
 * average; Dr 5982 or 5981 (meta expense_code), by the round / Cr the stock
 * account of the item. [To confirm with the accountant.] Part H finishes it.
 * Added by hand (batch 47).
 */
final class HatchUseType extends InputUseType
{
    public function key(): string
    {
        return 'hatch_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.hatch_use') ?? 'HU');
    }

    public function auditPrefix(): string
    {
        return 'agri.fishery.hatchery.use';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.hatch_use', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 200]]);

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('hatchery.errors.stock_line'));
            }
        }
    }
}
