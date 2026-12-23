<?php

namespace App\Modules\LivestockBooks\Support;

use App\Models\Voucher;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/** M30.02 A voucher of animals bought, sold or eaten is reversed, from whatever page: the heads go back with it. Added by hand (batch 25). */
final class TradeKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        // The unit first, as when a trade is written.
        if (($trade = self::tradeOf($voucher)) !== null) {
            Trades::hold($trade);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $trade = self::tradeOf($voucher);

        if ($trade === null) {
            return;
        }

        try {
            Trades::release($trade, (string) $voucher->reversal_reason, $voucher->reversed_by);
        } catch (LivestockException $e) {
            throw new VoucherException('livestock_heads', $e->userMessage(), ['field' => 'reason']);
        }
    }

    public static function tradeOf(Voucher $voucher): ?LivestockTrade
    {
        return in_array($voucher->voucher_type, Trades::VOUCHERS, true) ? LivestockTrade::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first() : null;
    }
}
