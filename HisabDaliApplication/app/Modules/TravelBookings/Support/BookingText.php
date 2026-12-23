<?php

namespace App\Modules\TravelBookings\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Support\Display;

/** M44.03 A booking or a receipt in a few lines for the customer, to copy and send by hand. No link and no names of travellers in it. Added by hand (batch 27). */
final class BookingText
{
    /** How the booking stands now. @param array<string, mixed> $money Payments::of */
    public static function state(Business $business, TravelBooking $booking, array $money): string
    {
        $t = fn (string $key, array $values = []): string => (string) __('travel_bookings.text.'.$key, $values);
        $code = Display::digits($booking->number());

        if ($booking->state === TravelBooking::CANCELLED) {
            return implode("\n", array_filter([(string) $business->name, $t('cancelled', ['code' => $code]), $money['held'] > 0 ? $t('to_back', ['amount' => Money::show($money['held'])]) : null]));
        }

        return implode("\n", array_filter([
            (string) $business->name, $t($booking->state === TravelBooking::WAITING ? 'waiting' : 'booking', ['code' => $code]), $t('group', ['name' => $booking->group->name, 'days' => $booking->group->daysText()]),
            $t('sum', ['amount' => Money::show($money['total'])]), $booking->state === TravelBooking::WAITING ? null : $t('paid', ['amount' => Money::show($money['paid'])]), $t('left', ['amount' => Money::show($money['left'])]),
            $booking->state !== TravelBooking::WAITING && $money['next'] !== null && $money['left'] > 0 ? $t('next', ['date' => BookingWords::day($money['next']['due_on']), 'amount' => Money::show($money['next']['left'])]) : null,
        ]));
    }

    /** One instalment that came in. @param array<string, mixed> $money Payments::of */
    public static function receipt(Business $business, TravelBooking $booking, Voucher $voucher, array $money): string
    {
        $t = fn (string $key, array $values = []): string => (string) __('travel_bookings.text.'.$key, $values);

        return implode("\n", array_filter([
            (string) $business->name, $t('receipt', ['number' => Display::digits((string) $voucher->number), 'date' => Display::date($voucher->voucher_date)]), $t('got', ['amount' => Money::show((int) $voucher->total_paisa), 'code' => Display::digits($booking->number())]),
            $t('left', ['amount' => Money::show($money['left'])]),
        ]));
    }
}
