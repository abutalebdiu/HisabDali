<?php

namespace App\Modules\DishUses\Support;

use App\Models\Voucher;
use App\Modules\DishUses\Models\RestUse;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Facades\DB;

/** M82.03 Raw material goes and comes back with its sale; its own voucher cannot be taken back while the sale stands. That of food thrown away can. Added by hand (batch 46). */
final class UseKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'dish_use' && DB::table('rest_use_lines as l')->join('rest_uses as u', 'u.id', '=', 'l.use_id')->where('l.voucher_id', $voucher->getKey())->where('l.state', 'taken')->where('u.kind', RestUse::SALE)->exists()) {
            throw new VoucherException('use_first', __('dish_uses.errors.from_sale'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        match ($voucher->voucher_type) {
            'sale' => Uses::unsold($voucher),
            'dish_use' => Uses::voucherGone($voucher),
            default => null,
        };
    }
}
