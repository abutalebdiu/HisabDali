<?php

namespace App\Modules\ConMaterials\Support\Types;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\InputUse\Support\InputUseType;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Collection;

/**
 * WM · con_material (con_material.v1, M45.04): materials used on a site, or
 * missing there. Stock and books move as in input_use (M06.03): each line
 * consume_out at the moving average; Dr 5992, or 5230 for what is missing
 * (meta expense_code), with the project as operation / Cr the stock account
 * of the item. Made through Support\Materials; a reversal from the general
 * page is followed by MaterialKeeper. Added by hand (batch 28).
 */
final class ConMaterialType extends InputUseType
{
    public const COST = '5992';

    public const LOSS = '5230';

    public function key(): string
    {
        return 'con_material';
    }

    public function prefix(): string
    {
        return (string) (config('hisabdali.vouchers.prefixes.con_material') ?? 'WM');
    }

    public function auditPrefix(): string
    {
        return 'service.contractor.material.voucher';
    }

    public function memo(Voucher $voucher): ?string
    {
        $note = trim((string) $voucher->notes);

        return mb_substr(__('vouchers.types.con_material', [], 'bn').' '.$voucher->number.($note !== '' ? ': '.$note : ''), 0, 250);
    }

    public function check(Voucher $voucher, Collection $lines): void
    {
        $this->requireKinds($lines, [VoucherLine::ITEM => [1, 200]]);

        if (! $voucher->operation_id) {
            throw new VoucherException('operation_required', __('con_materials.errors.project_needed'));
        }

        foreach ($lines as $line) {
            if (! $line->stock_location_id || Num::parse((string) $line->qty_base, Num::QTY) <= 0) {
                throw new VoucherException('bad_line', __('con_materials.errors.bad_line'));
            }
        }
    }
}
