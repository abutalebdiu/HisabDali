<?php

namespace App\Modules\TravelBookings\Support;

use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M44.03 Small words of the pages of bookings. Added by hand (batch 27). */
final class BookingWords
{
    /** "জানুয়ারি ২০২৭", or the word for what is late. */
    public static function month(string $key): string
    {
        return $key === 'late' ? (string) __('travel_bookings.due_states.late') : Display::digits(CarbonImmutable::parse($key.'-01')->locale(app()->getLocale() === 'bn' ? 'bn' : 'en')->translatedFormat('F Y'));
    }

    public static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }

    /** How the money of a booking stands, in words. @param array<string, mixed> $money Payments::of */
    public static function state(array $money): string
    {
        return (string) __('travel_bookings.money_states.'.$money['state'], ['days' => Display::number($money['late_days']), 'amount' => Money::show($money['late'])]);
    }

    /** For a box of money: "145000" or "145000.50". */
    public static function short(int $paisa): string
    {
        return $paisa % 100 === 0 ? (string) intdiv($paisa, 100) : Money::toTaka($paisa);
    }
}
