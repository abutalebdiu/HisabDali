<?php

namespace App\Modules\TravelBookings\Support;

use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelBookings\Support\Types\TravelReceiptType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\VoucherKeeper;

/**
 * M44.03 Vouchers of a booking that are reversed, from whatever page. The
 * order is the other way round of the writing: what was paid ahead only
 * while the journey is not income and nothing of it went back; the income
 * only while no money came in against what it left open. After it the
 * instalments stand as the money does. Added by hand (batch 27).
 */
final class BookingKeeper implements VoucherKeeper
{
    public static function beforeReverse(Voucher $voucher): void
    {
        // The booking is locked before the voucher, as when money is written.
        if (($row = self::booking($voucher)) === null || ! $voucher->isPosted()) {
            return;
        }

        if ($voucher->voucher_type === 'travel_receipt' && TravelReceiptType::to($voucher) === Payments::HELD) {
            $row->isIncome() && self::refuse('income_first');
            Payments::of($row)['held'] < (int) $voucher->total_paisa && self::refuse('refund_first');
        }

        if ($voucher->voucher_type === 'travel_income' && ($later = Payments::live($row)->where('voucher_type', 'travel_receipt')->where('meta->to', Payments::DUE))->exists()) {
            self::refuse('later_first', ['code' => $row->number(), 'amount' => Money::show((int) $later->sum('total_paisa'))]);
        }
    }

    public static function afterReverse(Voucher $voucher): void
    {
        if (($row = self::booking($voucher)) === null) {
            return;
        }

        if ((string) $row->income_voucher_id === (string) $voucher->getKey()) {
            $row->forceFill(['income_voucher_id' => null])->save();
        }

        DueSchedule::sync($row);
    }

    private static function booking(Voucher $voucher): ?TravelBooking
    {
        $booking = Payments::bookingOf($voucher);

        return $booking === null ? null : Bookings::lock($booking);
    }

    /** @param array<string, string> $values */
    private static function refuse(string $reason, array $values = []): never
    {
        throw new VoucherException('travel_'.$reason, __('travel_bookings.errors.'.$reason, $values), ['field' => 'reason']);
    }
}
