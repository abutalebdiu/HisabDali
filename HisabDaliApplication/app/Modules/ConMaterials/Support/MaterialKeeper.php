<?php

namespace App\Modules\ConMaterials\Support;

use App\Models\Voucher;
use App\Modules\ConMaterials\Models\ConMaterialPaper;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M45.04 A voucher of materials reversed on the general page: its paper is crossed out too, unless a count came after it. Added by hand (batch 28). */
final class MaterialKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'con_material') {
            return;
        }

        $paper = ConMaterialPaper::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', ConMaterialPaper::DONE)->first();

        try {
            // The site, then the paper, then the voucher: the same order as Materials::reverse().
            $paper && Materials::assertMayGo(Materials::lockPaper($paper));
        } catch (MaterialException $e) {
            throw new VoucherException($e->reason, $e->userMessage(), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'con_material' && Materials::voucherGone($voucher);
    }
}
