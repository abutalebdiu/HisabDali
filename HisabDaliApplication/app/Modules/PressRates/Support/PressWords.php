<?php

namespace App\Modules\PressRates\Support;

use App\Modules\Ledger\Support\Money;
use App\Support\Display;

/** M46 Sizes, colours and rates in words, for pages and papers. Added by hand (batch 28). */
final class PressWords
{
    /** "২৩ × ৩৬ ইঞ্চি" */
    public static function sheet(string|float|null $w, string|float|null $h, string $unit = 'in', ?string $locale = null): string
    {
        return self::size($w, $h).' '.__('press_rates.units.'.$unit, [], $locale);
    }

    /** "২৩ × ৩৬" */
    public static function size(string|float|null $w, string|float|null $h): string
    {
        return Display::digits(self::plain($w)).' × '.Display::digits(self::plain($h));
    }

    /** Thousandths of an inch as inches: "১১.৫". */
    public static function mil(int $mil): string
    {
        return Display::digits(self::plain(number_format($mil / 1000, 3, '.', '')));
    }

    /** "৪+০" */
    public static function colours(int $front, int $back): string
    {
        return Display::digits($front.'+'.$back);
    }

    /** "৳২,০০০.০০, এক রিম (৫০০ শিট)", or null while nobody has written it. */
    public static function rate(?int $paisa, string $basis): ?string
    {
        return $paisa === null ? null : Money::show($paisa).' / '.$basis;
    }

    /** Without zeros at the end: "8.500" is "8.5". */
    public static function plain(string|float|int|null $value): string
    {
        $text = (string) $value;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    /** Paisa as a number for a form box: "1250.5", empty when not written. */
    public static function box(?int $paisa): string
    {
        return $paisa === null ? '' : self::plain(Money::toTaka($paisa));
    }
}
