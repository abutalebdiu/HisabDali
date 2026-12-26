<?php

namespace App\Modules\SalePlans\Support;

use App\Models\Voucher;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\VoucherWatcher;

/** M63.05 A sale with instalments, money set against it or goods that came back, from whatever page: the plan follows. Added by hand (batch 38). */
final class PlanKeeper implements VoucherKeeper, VoucherWatcher
{
    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        self::follow($voucher);
    }

    public static function beforeReverse(Voucher $voucher): void {}

    public static function afterReverse(Voucher $voucher): void
    {
        self::follow($voucher);
    }

    private static function follow(Voucher $voucher): void
    {
        $sales = match (true) {
            $voucher->voucher_type === 'sale' => [(string) $voucher->getKey()],
            $voucher->voucher_type === 'sale_return' => [(string) $voucher->ref_voucher_id],
            in_array($voucher->voucher_type, SalesBook::CLOSERS, true) => array_filter(array_map(fn ($a) => (string) ($a['voucher_id'] ?? ''), (array) $voucher->metaValue('allocations', []))),
            default => [],
        };

        if (array_filter($sales) !== []) {
            SalePlan::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereIn('voucher_id', $sales)->orderBy('id')->get()->each(fn (SalePlan $p) => SalePlans::follow($p));
        }
    }
}
