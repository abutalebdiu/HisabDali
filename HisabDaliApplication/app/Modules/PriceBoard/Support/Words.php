<?php

namespace App\Modules\PriceBoard\Support;

use App\Modules\MarketPrices\Support\PriceUnits;
use App\Support\Display;
use Illuminate\Support\Carbon;

/** M29.02 Prices, days and changes in plain words. Added by hand (batch 25). */
final class Words
{
    /** "আজকের দাম", "গতকালের দাম", "৩ দিন আগের দাম". */
    public static function age(int $days): string
    {
        return (string) __('price_board.age.'.match ($days) {
            0 => 'today', 1 => 'yesterday', default => 'days'
        }, ['count' => Display::number($days)]);
    }

    /** "18-12" with the year only when it is another one. */
    public static function day(string $day, bool $year = false): string
    {
        $date = Carbon::parse($day);

        return Display::digits($date->format($year || $date->year !== Carbon::now('Asia/Dhaka')->year ? 'd-m-Y' : 'd-m'));
    }

    /**
     * "৳২০ (১.৬%) বেশি", "একই আছে", or null when there was no price then.
     *
     * @param  ?array{was: int, now: int, percent: float}  $change
     * @return ?array{arrow: string, text: string}
     */
    public static function change(?array $change, string $unit): ?array
    {
        if ($change === null) {
            return null;
        }

        $paisa = PriceUnits::toPaisa($change['now'], $unit) - PriceUnits::toPaisa($change['was'], $unit);

        if ($paisa === 0) {
            return ['arrow' => '=', 'text' => (string) __('price_board.change.same')];
        }

        return ['arrow' => $paisa > 0 ? '▲' : '▼', 'text' => (string) __('price_board.change.'.($paisa > 0 ? 'up' : 'down'), ['sum' => self::taka(abs($paisa)), 'percent' => self::percent($change['percent'])])];
    }

    public static function percent(float $percent): string
    {
        return Display::quantity(round(abs($percent), 1)).'%';
    }

    /** Whole taka without the paisa. */
    public static function taka(int $paisa): string
    {
        $shown = Display::money($paisa / 100);

        return $paisa % 100 === 0 ? mb_substr($shown, 0, -3) : $shown;
    }

    /** Plain taka for Excel and paper: "1255" or "1255.50", in the digits of the page. */
    public static function plain(?int $milli, string $unit): string
    {
        if ($milli === null) {
            return '—';
        }

        $paisa = PriceUnits::toPaisa($milli, $unit);

        return Display::number($paisa % 100 === 0 ? (string) intdiv($paisa, 100) : number_format($paisa / 100, 2, '.', ''));
    }
}
