<?php

namespace App\Modules\EventMoney\Support;

use App\Models\Voucher;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;
use Illuminate\Support\Str;

/**
 * M68.03 A paper of an event is taken back, from whatever page: its bill (the
 * event is booked again and the money stands as an advance), money that was
 * given back or kept (it stands for the customer again). Money that went back
 * to the customer already cannot be taken off a second time. Added by hand
 * (batch 40).
 */
final class EventKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        // The booking first, as EventMoney does it: two people who take back or give back at once wait for each other in one order.
        ($booking = self::booking($voucher)) === null || Bookings::lock($booking);

        if ($voucher->voucher_type === 'collection' && Str::isUuid($voucher->metaValue('event_booking_id'))
            // As it is now, not as the page read it: somebody may have given the money back since.
            && collect((array) Voucher::query()->withoutGlobalScope('business')->lockForUpdate()->find($voucher->getKey())?->metaValue('allocations', []))->contains(fn ($a) => ! empty($a['event_done']))) {
            throw new VoucherException('event_given_back', __('event_money.errors.given_back'), ['field' => 'reason']);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if ($voucher->party_id === null) {
            return;
        }

        if ($voucher->voucher_type === 'sale' && Str::isUuid($voucher->metaValue('event_booking_id'))) {
            $booking = EventBooking::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->first();
            $booking === null || EventMoney::unbilled($booking);
        } elseif ($voucher->voucher_type === 'sale_return' && ($booking = EventBooking::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('voucher_id', $voucher->ref_voucher_id)->first()) !== null) {
            EventMoney::settle(Bookings::lock($booking));
        } elseif (in_array($voucher->voucher_type, ['advance_back', 'income'], true)) {
            self::free($voucher);
        }
    }

    /** The event this paper belongs to, or null. */
    private static function booking(Voucher $voucher): ?EventBooking
    {
        $of = fn () => EventBooking::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id);

        return match ($voucher->voucher_type) {
            'sale', 'collection', 'advance_back' => Str::isUuid($id = $voucher->metaValue('event_booking_id')) ? $of()->find($id) : null,
            'sale_return' => $voucher->ref_voucher_id === null ? null : $of()->where('voucher_id', $voucher->ref_voucher_id)->first(),
            'income' => $voucher->operation_id === null ? null : $of()->find($voucher->operation_id),
            default => null,
        };
    }

    /** Money that was set against this paper is free again. */
    private static function free(Voucher $voucher): void
    {
        $paid = Voucher::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->where('party_id', $voucher->party_id)->where('voucher_type', 'collection')->where('status', Voucher::POSTED)
            ->whereRaw("meta->>'event_booking_id' IS NOT NULL")->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => (string) $voucher->getKey()]])])->orderBy('id')->lockForUpdate()->get();

        foreach ($paid as $row) {
            $meta = (array) $row->meta;
            $meta['allocations'] = array_values(array_filter((array) $meta['allocations'], fn ($a) => (string) ($a['voucher_id'] ?? '') !== (string) $voucher->getKey()));
            $row->forceFill(['meta' => $meta])->save();
        }

        // A bill that was open in the meantime takes it.
        $id = $paid->first()?->metaValue('event_booking_id');
        $booking = Str::isUuid($id) ? EventBooking::query()->withoutGlobalScope('business')->find($id) : null;
        $booking === null || EventMoney::settle(Bookings::lock($booking));
    }
}
