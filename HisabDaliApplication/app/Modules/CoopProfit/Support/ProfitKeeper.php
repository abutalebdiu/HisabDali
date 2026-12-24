<?php

namespace App\Modules\CoopProfit\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopProfit\Models\ProfitShare;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\Vouchers;

/**
 * M49.05 A voucher of shared profit taken back, from whatever page: the
 * sharing of a year only while nothing of it was given, and then all its
 * vouchers together; a part put into the savings only while it is still
 * there. Added by hand (batch 31).
 */
final class ProfitKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        if (! in_array($voucher->voucher_type, ['coop_profit', Payouts::TYPE], true)) {
            return;
        }

        Members::lock(Business::query()->findOrFail($voucher->business_id));

        if (! $voucher->fresh()?->isPosted()) {
            return;
        }

        if ($voucher->voucher_type === 'coop_profit') {
            $share = self::share($voucher);

            // The other vouchers of a year that is undone already follow without a question.
            if ($share?->isBooked() && Payouts::taken($share)) {
                throw new VoucherException('coop_profit_given', __('coop_profit.errors.given', ['year' => $share->year_name]), ['field' => 'reason']);
            }

            return;
        }

        if (Payouts::toSavings($voucher) && Savings::bySeries($voucher->party)[Savings::MAIN] < (int) $voucher->total_paisa) {
            throw new VoucherException('coop_profit_spent', __('coop_profit.errors.spent', ['name' => $voucher->party->name]), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $share = $voucher->voucher_type === 'coop_profit' ? self::share($voucher) : null;

        if (! $share?->isBooked()) {
            return;
        }

        ProfitShares::undone($share);

        foreach ($share->vouchers()->where('status', Voucher::POSTED)->get() as $other) {
            Vouchers::reverse($other, (string) $voucher->reversal_reason, $voucher->reversed_by);
        }
    }

    public static function share(Voucher $voucher): ?ProfitShare
    {
        return ProfitShare::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->whereKey($voucher->meta['share_id'] ?? null)->first();
    }
}
