<?php

namespace App\Modules\Livestock\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * LU · livestock_use (livestock_use.v1, M30.02): feed, medicine or lime out
 * of the own stock for an animal, a batch or a pond. Stock and books move as
 * in input_use (M06.03): each line consume_out at the moving average; Dr
 * 5981 or 5982 (meta expense_code) with the asset and, of a batch, its
 * operation / Cr the stock account of the item. Made and reversed only
 * through its record (Records). Added by hand (batch 25).
 */
final class LivestockUseType extends InputUseType
{
    public function key(): string
    {
        return 'livestock_use';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.livestock_use') ?? 'LU');
    }

    public function auditPrefix(): string
    {
        return 'agri.livestock.use';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.livestock_use', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 10]]);

        if ($voucher->asset_id === null || ! LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('asset_id', $voucher->asset_id)->exists()) {
            throw new VoucherException('unit_required', __('livestock.errors.unit'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('livestock.errors.stock_line'));
            }
        }
    }
}
