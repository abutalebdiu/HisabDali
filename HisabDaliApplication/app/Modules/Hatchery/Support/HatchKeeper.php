<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Voucher;
use App\Modules\Hatchery\Models\HatchBroodMove;
use App\Modules\Hatchery\Models\HatchCost;
use App\Modules\Hatchery\Models\HatchSale;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M85.05 Vouchers of the hatchery on the general page: a sale taken back there
 * gives the fish back too; the voucher of what was used goes only with its
 * line, so that the round keeps saying what was used in it. Added by hand (batch 47).
 */
final class HatchKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (self::costOf($voucher)?->isUndone() === false) {
            throw new VoucherException('hatch_cost_first', __('hatchery.errors.from_round'), ['field' => 'reason']);
        }

        if (($sale = self::saleOf($voucher)) !== null) {
            HatchSales::hold($sale);
        } elseif (($move = self::broodOf($voucher)) !== null) {
            Broods::lock($move->brood);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        try {
            if (($sale = self::saleOf($voucher)) !== null) {
                HatchSales::release($sale, (string) $voucher->reversal_reason, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
            } elseif (($move = self::broodOf($voucher)) !== null) {
                Broods::cross($move, (string) $voucher->reversal_reason, $voucher->reversed_by === null ? null : (string) $voucher->reversed_by);
            }
        } catch (HatchException $e) {
            throw new VoucherException('hatchery', $e->userMessage(), ['field' => 'reason']);
        }
    }

    private static function costOf(Voucher $voucher): ?HatchCost
    {
        return in_array($voucher->voucher_type, ['hatch_use', 'expense'], true) ? HatchCost::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }

    private static function saleOf(Voucher $voucher): ?HatchSale
    {
        return $voucher->voucher_type === 'livestock_sale' ? HatchSale::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }

    private static function broodOf(Voucher $voucher): ?HatchBroodMove
    {
        return $voucher->voucher_type === 'livestock_sale' ? HatchBroodMove::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('brood')->first() : null;
    }
}
