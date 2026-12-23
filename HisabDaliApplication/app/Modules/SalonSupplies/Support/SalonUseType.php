<?php

namespace App\Modules\SalonSupplies\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * SU · salon_use (salon_use.v1, M42.05): cosmetics out of the own stock used
 * on customers. Stock and books move as in input_use (M06.03): each line
 * consume_out at the moving average; Dr 5989 (meta expense_code) / Cr the
 * stock account of the item. Made and taken back only through its row
 * (Usage). Added by hand (batch 26).
 */
final class SalonUseType extends InputUseType
{
    public function key(): string
    {
        return 'salon_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.salon_use') ?? 'SU');
    }

    public function auditPrefix(): string
    {
        return 'service.salon.supply.use';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.salon_use', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 200]]);

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('salon_supplies.errors.stock_line'));
            }
        }
    }
}
