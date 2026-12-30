<?php

namespace App\Modules\Hatchery\Support;

use App\Modules\Hatchery\Models\HatchLot;
use App\Modules\Hatchery\Models\HatchSale;
use App\Modules\Hatchery\Models\HatchSaleLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\Display;

/** M85.05 Spawn and fry in his own words: 850 গ্রাম, 1.2 কেজি, 12,500টি. Added by hand (batch 47). */
final class HatchWords
{
    /** Grams of spawn or pieces of fry. */
    public static function qty(int $qty, string $unit, ?string $locale = null): string
    {
        if ($unit !== 'gram') {
            return (string) __('hatchery.n_piece', ['n' => Display::quantity($qty)], $locale);
        }

        return abs($qty) >= 1000 ? (string) __('hatchery.n_kg', ['n' => Display::quantity(Num::format($qty, 3))], $locale) : (string) __('hatchery.n_gram', ['n' => Display::quantity($qty)], $locale);
    }

    public static function left(HatchLot $lot, int $left): string
    {
        return self::qty($left, $lot->unit);
    }

    /** "রেণু · রুই", "পোনা · রুই, আঙুলে". */
    public static function lot(HatchLot $lot, ?string $locale = null): string
    {
        return __('hatchery.stages.'.$lot->stage, [], $locale).' · '.$lot->species.(filled($lot->size) ? ', '.$lot->size : '');
    }

    /** A lot in a list to pick from. Needs run.operation. */
    public static function option(HatchLot $lot, int $left): string
    {
        return (string) __('hatchery.lot_option', ['lot' => self::lot($lot), 'left' => self::left($lot, $left), 'round' => Display::digits((string) $lot->run?->operation?->code), 'day' => Display::date($lot->day)]);
    }

    /** "৩.৫ হাজার, হাজার ৳৮০০.০০": what was sold of a lot. */
    public static function said(HatchSaleLine $line, ?string $locale = null): string
    {
        return Display::quantity($line->said_qty).' '.__('hatchery.units.'.$line->said_unit, [], $locale).($line->free_qty > 0 ? ' + '.__('hatchery.free', ['n' => self::qty($line->free_qty, $line->lot->unit, $locale)], $locale) : '');
    }

    public static function rate(HatchSaleLine $line, ?string $locale = null): string
    {
        return (string) __('hatchery.rate_said', ['unit' => __('hatchery.units.'.$line->said_unit, [], $locale), 'rate' => Money::show($line->rate_paisa)], $locale);
    }

    /** "রেণু · রুই ৫০০ গ্রাম; পোনা · কাতলা ৩ হাজার". Needs lines.lot. */
    public static function sale(HatchSale $sale, ?string $locale = null): string
    {
        return $sale->lines->map(fn (HatchSaleLine $l) => self::lot($l->lot, $locale).' '.self::said($l, $locale))->implode('; ');
    }

    /** What to copy into a message to the buyer: only this one sale. */
    public static function message(string $business, HatchSale $sale): string
    {
        $due = $sale->voucher?->duePaisa() ?? 0;

        return implode("\n", [$business, Display::date($sale->day), ...$sale->lines->map(fn (HatchSaleLine $l) => self::lot($l->lot).' '.self::said($l).', '.self::rate($l).' = '.Money::show($l->amount_paisa))->all(),
            (string) __('hatchery.message.total', ['total' => Money::show($sale->total_paisa)]), $due > 0 ? (string) __('hatchery.message.due', ['due' => Money::show($due)]) : (string) __('hatchery.message.paid')]);
    }

    /** "মা ১২, বাবা ১০". @param array{females: int, males: int} $heads */
    public static function heads(array $heads): string
    {
        return (string) __('hatchery.heads', ['f' => Display::number($heads['females']), 'm' => Display::number($heads['males'])]);
    }
}
