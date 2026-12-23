<?php

namespace App\Modules\Rentals\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M39 Words of the rental pages, in the language of the page. Added by hand (batch 24). */
final class RentalWords
{
    /** "২৬-১২-২০২৬, ০৮:৩০" in Dhaka. */
    public static function time(?\DateTimeInterface $at): string
    {
        return $at === null ? '' : Display::digits(CarbonImmutable::instance($at)->setTimezone('Asia/Dhaka')->format('d-m-Y, H:i'));
    }

    /** For a box of the type datetime-local. */
    public static function box(?\DateTimeInterface $at): ?string
    {
        return $at === null ? null : CarbonImmutable::instance($at)->setTimezone('Asia/Dhaka')->format('Y-m-d\TH:i');
    }

    /** "২৬-১২-২০২৬, ০৮:০০ – ২০:০০", or with both days when they differ. */
    public static function span(\DateTimeInterface $from, \DateTimeInterface $to): string
    {
        [$a, $b] = [CarbonImmutable::instance($from)->setTimezone('Asia/Dhaka'), CarbonImmutable::instance($to)->setTimezone('Asia/Dhaka')];

        return self::time($a).' – '.($a->isSameDay($b) ? Display::digits($b->format('H:i')) : self::time($b));
    }

    public static function state(string $state): string
    {
        return (string) __('rentals.states.'.$state);
    }

    /** "১.৫ দিন", "৪ ঘণ্টা", "আধা দিন", "এককালীন" */
    public static function units(string $unit, float $units): string
    {
        return in_array($unit, ['hour', 'day'], true) || $units !== 1.0 ? (string) __('rentals.units_of.'.$unit, ['n' => self::plain($units)]) : (string) __('rentals.units.'.$unit);
    }

    /** 1.50 to "১.৫", 2.0 to "২". */
    public static function plain(float $n): string
    {
        return Display::number(rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.'));
    }

    public static function vehicle(Rental $rental): string
    {
        return $rental->asset === null ? '' : Vehicles::label($rental->asset);
    }

    /** "৩ ঘণ্টা ২০ মিনিট", "২ দিন ৪ ঘণ্টা" */
    public static function length(int $minutes): string
    {
        $minutes = max(0, $minutes);
        [$days, $hours, $rest] = [intdiv($minutes, 1440), intdiv($minutes % 1440, 60), $minutes % 60];
        $parts = array_filter(['days' => $days, 'hours' => $hours, 'minutes' => $days > 0 ? 0 : $rest]);

        return $parts === [] ? (string) __('rentals.length.minutes', ['n' => Display::number(0)]) : collect($parts)->map(fn (int $n, string $key) => __('rentals.length.'.$key, ['n' => Display::number($n)]))->implode(' ');
    }

    /** "700", or "700.50", for a box. */
    public static function short(int $paisa): string
    {
        return $paisa % 100 === 0 ? (string) intdiv($paisa, 100) : Money::toTaka($paisa);
    }
}
