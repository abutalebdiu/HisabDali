<?php

namespace App\Modules\HotelBills\Support;

use App\Models\Voucher;
use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Models\HotelStayNight;
use App\Modules\HotelStays\Support\Stays;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Str;

/**
 * M69.04 A paper of a stay is taken back, from whatever page: a bill of rooms
 * (its nights are to be billed again, and a guest who had left is in the
 * house again), food on the room (money is free again), money that was given
 * back or kept (it stands for the guest again). Money that went back to the
 * guest already cannot be taken off a second time. Added by hand (batch 41).
 */
final class StayKeeper implements VoucherKeeper
{
    /** For Sales\Support\SalesService, before it locks the bill: the stay first, as StayMoney does it. A return writes the commission of the agent anew, so without this it and the desk could wait for each other. */
    public static function asked(Voucher $voucher): void
    {
        ($stay = self::stay($voucher)) === null || Stays::lock($stay);
    }

    public static function beforeReverse(Voucher $voucher): void
    {
        // The stay first, as StayMoney does it: two people who take back or give back at once wait for each other in one order.
        self::asked($voucher);

        if (in_array($voucher->voucher_type, ['collection', 'hotel_agent_due'], true) && Str::isUuid($voucher->metaValue('hotel_stay_id'))
            // As it is now, not as the page read it: somebody may have given the money back since.
            && collect((array) Voucher::query()->withoutGlobalScope('business')->lockForUpdate()->find($voucher->getKey())?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['hotel_done']))) {
            throw new VoucherException('hotel_given_back', __('hotel_bills.errors.given_back'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->party_id === null) {
            return;
        }

        if ($voucher->voucher_type === 'sale' && Str::isUuid($voucher->metaValue('hotel_stay_id'))) {
            ($stay = self::stay($voucher)) === null || self::unbilled($stay, $voucher);
        } elseif (in_array($voucher->voucher_type, ['collection', 'hotel_agent_due', 'sale_return'], true)) {
            ($stay = self::stay($voucher)) === null || StayMoney::settle(Stays::lock($stay));
        } elseif (in_array($voucher->voucher_type, ['advance_back', 'income'], true)) {
            self::free($voucher);
        }
    }

    /** A bill does not stand any more: its nights are open again, and with them the stay; the money is set against what is left. */
    private static function unbilled(HotelStay $stay, Voucher $sale): void
    {
        $row = Stays::lock($stay);
        $nights = HotelStayNight::query()->withoutGlobalScope('business')->where('voucher_id', $sale->getKey())->pluck('id')->all();
        $nights === [] || Stays::billed($nights, null);

        try {
            $sale->metaValue('hotel_kind') === StayMoney::ROOMS && $row->state === HotelStay::OUT ? StayMoney::backIn($row, null, $sale->reversed_by ?? null) : StayMoney::settle($row);
        } catch (HotelException $e) {
            // Such as: somebody else has the room now.
            throw new VoucherException('hotel_stay', $e->userMessage(), ['field' => 'reason']);
        }
    }

    /** The stay this paper belongs to, or null. */
    private static function stay(Voucher $voucher): ?HotelStay
    {
        $of = fn () => HotelStay::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id);
        $named = fn (?Voucher $v) => $v !== null && Str::isUuid($id = $v->metaValue('hotel_stay_id')) ? $of()->find($id) : null;

        return match ($voucher->voucher_type) {
            'sale', 'collection', 'hotel_agent_due', 'advance_back' => $named($voucher),
            'sale_return' => $voucher->ref_voucher_id === null ? null : $named(Voucher::query()->withoutGlobalScope('business')->find($voucher->ref_voucher_id)),
            'income' => $voucher->operation_id === null ? null : $of()->find($voucher->operation_id),
            default => null,
        };
    }

    /** Money that was set against this paper is free again. */
    private static function free(Voucher $voucher): void
    {
        $paid = Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('party_id', $voucher->party_id)->whereIn('voucher_type', ['collection', 'hotel_agent_due'])->where('status', Voucher::POSTED)
            ->whereRaw("meta->>'hotel_stay_id' IS NOT NULL")->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => (string) $voucher->getKey()]])])->orderBy('id')->lockForUpdate()->get();

        foreach ($paid as $row) {
            $meta = (array) $row->meta;
            $meta['allocations'] = array_values(array_filter((array) $meta['allocations'], fn ($a) => (string) ($a['voucher_id'] ?? '') !== (string) $voucher->getKey()));
            $row->forceFill(['meta' => $meta])->save();
        }

        // A bill that was open in the meantime takes it.
        $stay = $paid->isEmpty() ? null : self::stay($paid->first());
        $stay === null || StayMoney::settle(Stays::lock($stay));
    }
}
