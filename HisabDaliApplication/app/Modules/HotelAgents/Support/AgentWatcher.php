<?php

namespace App\Modules\HotelAgents\Support;

use App\Models\Voucher;
use App\Modules\HotelAgents\Models\HotelAgentStay;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Vouchers\Support\VoucherKeeper;
use App\Modules\Vouchers\Support\VoucherWatcher;
use Illuminate\Support\Str;

/** M69.05 A bill of a stay is written, lowered by a return, or taken back, from whatever page: the commission of its agent follows in the same transaction. Added by hand (batch 41). */
final class AgentWatcher implements VoucherKeeper, VoucherWatcher
{
    public static function created(Voucher $voucher, string $origin, string $channel): void
    {
        self::follow($voucher);
    }

    public static function beforeReverse(Voucher $voucher): void
    {
        // The stay first, as everybody does who writes on it.
        ($stay = self::stay($voucher)) === null || Stays::lock($stay);
    }

    public static function afterReverse(Voucher $voucher): void
    {
        $voucher->voucher_type === 'expense' ? Commissions::takenBack($voucher) : self::follow($voucher);
    }

    private static function follow(Voucher $voucher): void
    {
        $stay = in_array($voucher->voucher_type, ['sale', 'sale_return'], true) ? self::stay($voucher) : null;
        $stay === null || Commissions::sync(Stays::lock($stay), $voucher->created_by, $voucher->status === Voucher::POSTED ? $voucher->voucher_date->toDateString() : null);
    }

    /** The stay of this paper, when an agent sent it; quick to say no. */
    private static function stay(Voucher $voucher): ?HotelStay
    {
        $id = match ($voucher->voucher_type) {
            'sale' => $voucher->metaValue('hotel_stay_id'),
            'sale_return' => $voucher->operation_id ?? ($voucher->ref_voucher_id === null ? null : Voucher::query()->withoutGlobalScope('business')->find($voucher->ref_voucher_id)?->metaValue('hotel_stay_id')),
            'expense' => $voucher->metaValue('hotel_agent_stay') === null ? null : $voucher->operation_id,
            default => null,
        };

        return Str::isUuid($id) && HotelAgentStay::query()->withoutGlobalScope('business')->where('stay_id', $id)->exists() ? HotelStay::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->find($id) : null;
    }
}
