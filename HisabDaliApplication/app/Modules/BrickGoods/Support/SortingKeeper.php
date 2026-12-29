<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Voucher;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M72.04 A voucher brick_stock is taken back, from whatever page: the season is locked first, what was put right on its bricks goes, and they wait for sorting again. Added by hand (batch 43). */
final class SortingKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type !== 'brick_stock') {
            return;
        }

        $season = BrickSeason::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('operation_id', $voucher->operation_id)->first();
        $season === null || Seasons::lock($season);
        Sortings::goes($voucher);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'brick_stock' && Sortings::takenBack($voucher);
    }
}
