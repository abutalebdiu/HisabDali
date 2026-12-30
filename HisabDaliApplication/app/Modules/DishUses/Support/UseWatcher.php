<?php

namespace App\Modules\DishUses\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Vouchers\Support\VoucherWatcher;
use Illuminate\Support\Facades\DB;

/** M82.03 Every sale with food of the menu, from the counter, a bill of the table, the sale form or a bill made without internet, takes its raw material out of the stock. One indexed look-up for any other business. Added by hand (batch 46). */
final class UseWatcher implements VoucherWatcher
{
    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        if ($voucher->voucher_type !== 'sale') {
            return;
        }

        $items = $voucher->lines->pluck('item_id')->filter()->unique()->values();

        if ($items->isEmpty() || ! DB::table('rest_dish_sizes')->whereIn('item_id', $items)->exists()) {
            return;
        }

        $b = Business::query()->findOrFail($voucher->business_id);

        if (ModuleSwitch::on($b, 'M82') && ModuleSwitch::on($b, 'M09') && CutSetting::on($b)) {
            Uses::sold($b, $voucher);
        }
    }
}
