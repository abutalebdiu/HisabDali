<?php

namespace App\Modules\PoultryEggs\Support;

use App\Support\Display;

/** M57.04 Numbers of eggs in words. Added by hand (batch 35). */
final class EggWords
{
    /** "৩৬৭টি (১২ ট্রে ৭টি)"; under one tray only the pieces. */
    public static function both(int $pieces, ?string $locale = null): string
    {
        $tray = EggSettings::tray();
        $all = (string) __('poultry_eggs.n_eggs', ['n' => Display::number($pieces)], $locale);

        return abs($pieces) < $tray ? $all : $all.' ('.self::trays($pieces, $locale).')';
    }

    /** "১২ ট্রে ৭টি". */
    public static function trays(int $pieces, ?string $locale = null): string
    {
        $tray = EggSettings::tray();
        $loose = abs($pieces) % $tray;
        $whole = intdiv(abs($pieces), $tray);
        $words = implode(' ', array_filter([
            $whole > 0 ? (string) __('poultry_eggs.n_trays', ['n' => Display::number($whole)], $locale) : null,
            $loose > 0 || $whole === 0 ? (string) __('poultry_eggs.n_eggs', ['n' => Display::number($loose)], $locale) : null,
        ]));

        return $pieces < 0 ? '- '.$words : $words;
    }

    /** Eggs of 100 birds: "৮২.৫"; null without birds. */
    public static function share(int $laid, int $birds): ?string
    {
        return $birds < 1 ? null : Display::quantity(round($laid * 100 / $birds, 1));
    }
}
