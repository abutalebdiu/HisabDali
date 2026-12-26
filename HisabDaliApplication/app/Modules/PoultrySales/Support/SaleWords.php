<?php

namespace App\Modules\PoultrySales\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\TradeWords;
use App\Modules\PoultryEggs\Support\EggWords;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultrySales\Models\PoultrySale;
use App\Support\Display;

/** M57.04 A sale in the farmer's own words, for the list, the receipt and the text to send. Added by hand (batch 35). */
final class SaleWords
{
    /** "ডিম ১২ ট্রে ৭টি", "মুরগি ৫০টি, ৯৫ কেজি". */
    public static function what(LivestockTrade $trade, ?PoultrySale $sale, ?string $locale = null): string
    {
        $line = $trade->lines->first();
        $t = fn (string $key, array $values = []) => (string) __('poultry_sales.'.$key, $values, $locale);

        return match (true) {
            $line === null => '',
            $line->what === 'eggs' => $t('whats.eggs').' '.EggWords::both((int) $line->qty, $locale),
            $line->what === 'heads' => $t($trade->batch?->unit->kind === 'duck' ? 'ducks_sold' : 'birds_sold', ['list' => implode(', ', array_filter([$t('n_birds', ['n' => Display::number((int) $line->heads)]), $line->qty === null ? null : $t('n_kg', ['n' => Display::quantity($line->qty)])]))]),
            in_array($sale?->what, ['litter', 'bags'], true) => $t('whats.'.$sale->what).' '.Display::quantity($line->qty).' '.__('livestock_books.units.'.$line->unit, [], $locale),
            default => TradeWords::line($line, $locale),
        };
    }

    /** "ট্রে ৳৩৩০.০০"; "" when only the whole price was said. */
    public static function rate(?PoultrySale $sale, ?string $locale = null): string
    {
        if ($sale === null || $sale->price_by === 'all') {
            return '';
        }

        $unit = $sale->price_by === 'unit' ? (string) __('livestock_books.units.'.$sale->count_unit, [], $locale) : (string) __('poultry_sales.price_units.'.$sale->price_by, [], $locale);

        return (string) __('poultry_sales.rate_said', ['unit' => $unit, 'rate' => Money::show($sale->rate_paisa)], $locale);
    }

    /** What the buyer took off: "২ কেজি, ৳১০০.০০ (পথে মারা গেছে)"; "" when nothing. */
    public static function cut(?PoultrySale $sale, ?string $locale = null): string
    {
        if ($sale === null) {
            return '';
        }

        $words = implode(', ', array_filter([$sale->cut_kg ? (string) __('poultry_sales.n_kg', ['n' => Display::quantity($sale->cut_kg)], $locale) : null, $sale->cut_paisa > 0 ? Money::show($sale->cut_paisa) : null]));

        return $words === '' ? '' : $words.($sale->cut_note ? ' ('.$sale->cut_note.')' : '');
    }

    /** The flock it was of, or that all were sold together. */
    public static function from(LivestockTrade $trade): string
    {
        return $trade->batch === null ? '' : Flocks::name($trade->batch);
    }

    /** What to copy into a message to the buyer: only this one sale, no other money of the farm. */
    public static function message(string $business, LivestockTrade $trade, ?PoultrySale $sale, ?string $locale = null): string
    {
        $t = fn (string $key, array $values = []) => (string) __('poultry_sales.message.'.$key, $values, $locale);
        $due = $trade->voucher?->duePaisa() ?? 0;

        return implode("\n", array_filter([
            $business, $t('day', ['day' => Display::date($trade->done_on)]), self::what($trade, $sale, $locale).(self::rate($sale, $locale) === '' ? '' : ', '.self::rate($sale, $locale)),
            self::cut($sale, $locale) === '' ? null : $t('cut', ['cut' => self::cut($sale, $locale)]), $t('total', ['total' => Money::show($trade->total_paisa)]),
            $due > 0 ? $t('due', ['due' => Money::show($due)]) : $t('paid'),
        ]));
    }
}
