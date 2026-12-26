<?php

namespace App\Modules\Serials\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Vouchers\Support\VoucherWatcher;
use App\Modules\Warranties\Support\Warranties;
use Illuminate\Support\Facades\DB;

/**
 * M63.01, M63.02 The one place that ties pieces with a number to the voucher
 * that moved them, whatever page, phone or service wrote it, and gives what
 * was sold its warranty. Quick to say no: only purchases, sales and returns
 * of a business with goods of a phone shop.
 *
 * A number that is wrong (not in stock, of another good) refuses the voucher;
 * one that is missing does not: a bill made without internet, an order of the
 * online shop or another service is kept, says "numbers to write", and one
 * notice goes out. Where a person sits at the page, PageSale refuses that
 * before the voucher is written. Added by hand (batch 38).
 */
final class SerialWatcher implements VoucherWatcher
{
    public const TYPES = ['purchase', 'sale', 'sale_return', 'purchase_return'];

    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        if (! in_array($voucher->voucher_type, self::TYPES, true) || ! self::has($voucher)) {
            return;
        }

        match ($voucher->voucher_type) {
            'purchase' => SerialBook::bought($voucher),
            'sale' => self::sold($voucher),
            'sale_return' => self::back($voucher),
            'purchase_return' => SerialBook::sentBack($voucher),
        };
    }

    private static function sold(Voucher $voucher): void
    {
        $waits = SerialBook::sold($voucher);
        Warranties::follow($voucher);
        $waits && DB::afterCommit(fn () => SerialNotices::waits($voucher));
    }

    private static function back(Voucher $voucher): void
    {
        SerialBook::returned($voucher);
        $sale = $voucher->ref_voucher_id === null ? null : Voucher::query()->withoutGlobalScope('business')->find($voucher->ref_voucher_id);
        $sale === null || Warranties::follow($sale);
    }

    private static function has(Voucher $voucher): bool
    {
        $items = $voucher->lines->pluck('item_id')->filter()->unique()->values();

        return $items->isNotEmpty() && PhoneGood::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereIn('item_id', $items)->exists()
            && ModuleSwitch::on(Business::query()->findOrFail($voucher->business_id), 'M63');
    }
}
