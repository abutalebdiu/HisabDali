<?php

namespace App\Modules\BuyerAdvances\Support;

use App\Models\Voucher;
use App\Modules\BuyerAdvances\Models\BuyerAdvance;
use App\Modules\BuyerAdvances\Models\BuyerAdvanceMove;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M59.04 A paper of a booking is taken back, from whatever page. The money of
 * a booking cannot go away under a sale that used it or a return of it; a
 * sale, a return or a "kept" that goes away lets the booking stand again.
 * Added by hand (batch 36).
 */
final class AdvanceKeeper implements VoucherKeeper
{
    private const TYPES = ['collection', 'advance_back', 'income'];

    public static function beforeReverse(Voucher $voucher): void
    {
        $move = self::moveOf($voucher);

        if ($move === null) {
            return;
        }

        $a = self::lock((string) $move->buyer_advance_id);

        if ($move->kind === 'taken' && Advances::left($a) < (int) $voucher->total_paisa) {
            throw new VoucherException('advance_used', __('buyer_advances.errors.used_already'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->voucher_type === 'livestock_sale') {
            $trade = LivestockTrade::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
            $ids = $trade === null ? [] : BuyerAdvanceMove::query()->withoutGlobalScope('business')->where('livestock_trade_id', $trade->getKey())->orderBy('buyer_advance_id')->pluck('buyer_advance_id');

            foreach ($ids as $id) {
                self::again(self::lock((string) $id), BuyerAdvance::USED);
            }

            return;
        }

        $move = self::moveOf($voucher);

        if ($move !== null && $move->kind !== 'taken') {
            self::again(self::lock((string) $move->buyer_advance_id), BuyerAdvance::CALLED_OFF);
        }
    }

    /** The booking stands again, when nobody else booked the animal meanwhile; else it stays as it is and its money is shown as to be settled. */
    private static function again(BuyerAdvance $a, string $was): void
    {
        $taken = $a->livestock_unit_id !== null && BuyerAdvance::query()->withoutGlobalScope('business')->where('livestock_unit_id', $a->livestock_unit_id)->where('state', BuyerAdvance::OPEN)->whereKeyNot($a->getKey())->exists();
        $a->state === $was && ! $taken && $a->forceFill(['state' => BuyerAdvance::OPEN, 'reason' => null])->save();
    }

    private static function moveOf(Voucher $voucher): ?BuyerAdvanceMove
    {
        return in_array($voucher->voucher_type, self::TYPES, true) ? BuyerAdvanceMove::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }

    private static function lock(string $id): BuyerAdvance
    {
        return BuyerAdvance::query()->withoutGlobalScope('business')->whereKey($id)->with(['moves.voucher', 'moves.trade'])->lockForUpdate()->firstOrFail();
    }
}
