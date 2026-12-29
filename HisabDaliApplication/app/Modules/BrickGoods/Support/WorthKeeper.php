<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Voucher;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\VoucherWatcher;

/**
 * M72.04 Told of every voucher that is a cost of a season, whatever page wrote
 * it: when one is taken back the bricks sorted since lose their share of it
 * (PutRight), and when one is written in its place they take it again. Also of
 * bricks that come back from a buyer after that. The
 * season is locked before anything of the voucher is, but after the wages: in
 * vouchers.keepers this stands behind WorkWages\Support\WageKeeper. Added by
 * hand (batch 44).
 */
final class WorthKeeper implements VoucherKeeper, VoucherWatcher
{
    /** Written by the bricks themselves. */
    private const OWN = ['brick_stock', 'brick_worth'];

    /** Goods that may come back at the cost of the day they went. */
    private const SOLD = ['sale', 'sale_return'];

    /** @throws VoucherException worth_alone */
    public static function beforeReverse(Voucher $voucher): void
    {
        $voucher->voucher_type !== 'brick_worth' || throw new VoucherException('worth_alone', __('brick_goods.errors.worth_alone'));

        foreach (self::seasons($voucher) as [$season]) {
            Seasons::lock($season);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        foreach (self::seasons($voucher) as [$season, $paisa]) {
            $paisa <= 0 || PutRight::gone($voucher, $season, $paisa, $voucher->reversed_by);
        }

        in_array($voucher->voucher_type, self::SOLD, true) && PutRight::cameBack($voucher, $voucher->reversed_by);
    }

    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        foreach (self::seasons($voucher) as [$season, $paisa]) {
            $old = $paisa > 0 && $voucher->ref_voucher_id !== null ? Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('status', Voucher::REVERSED)->find($voucher->ref_voucher_id) : null;

            if ($old !== null) {
                PutRight::anew($voucher, $old, Seasons::lock($season), $paisa, $voucher->created_by);
            } elseif ($paisa < 0) {
                PutRight::hold($voucher, Seasons::lock($season), $voucher->created_by);
            }
        }

        $voucher->voucher_type === 'sale_return' && PutRight::cameBack($voucher, $voucher->created_by);
    }

    /** @return list<array{0: BrickSeason, 1: int}> seasons this voucher is a cost of, and how much */
    private static function seasons(Voucher $voucher): array
    {
        if (in_array($voucher->voucher_type, self::OWN, true) || ($voucher->operation_id === null && $voucher->lines->whereNotNull('operation_id')->isEmpty())) {
            return [];
        }

        // Nobody but a kiln has seasons: everybody else's voucher is done with one small look.
        if (! BrickSeason::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->exists()) {
            return [];
        }

        $costs = KilnCosts::ofVoucher($voucher);

        return $costs === [] ? [] : BrickSeason::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereIn('operation_id', array_keys($costs))->orderBy('id')->get()->map(fn (BrickSeason $s) => [$s, $costs[(string) $s->operation_id]])->all();
    }
}
