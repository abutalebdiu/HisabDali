<?php

namespace App\Modules\FatSales\Support;

use App\Modules\FatSales\Models\FatSale;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Illuminate\Support\Collection;

/** M59.04 A sale in the farmer's own words: the sums of one form, a kilo, the place and the text to send. Added by hand (batch 36). */
final class FatSaleWords
{
    /**
     * Sums of the sales of one form that stand.
     *
     * @param  Collection<int, FatSale>  $sales
     * @return array{price: int, advance: int, paid: int, due: int, toll: int, broker: int, transport: int, costs: int}
     */
    public static function sums(Collection $sales): array
    {
        $on = $sales->reject(fn (FatSale $s) => $s->trade->isUndone());
        $on = $on->isEmpty() ? $sales : $on;
        $used = array_sum(array_intersect_key(FatSales::used($sales), $on->keyBy('livestock_trade_id')->all()));
        $price = (int) $on->sum(fn (FatSale $s) => $s->trade->total_paisa);
        $paid = (int) $on->sum(fn (FatSale $s) => (int) $s->trade->voucher?->paid_paisa);
        $costs = array_map(fn (string $c) => (int) $on->sum(fn (FatSale $s) => $s->trade->{$c.'_paisa'}), array_combine(FatSales::COSTS, FatSales::COSTS));

        return ['price' => $price, 'advance' => $used, 'paid' => $paid, 'due' => $price - $paid - $used] + $costs + ['costs' => array_sum($costs)];
    }

    /** "৩৫০ কেজি, কেজি ৳৩০০.০০"; "" when nobody weighed it. */
    public static function kilos(FatSale $sale, ?string $locale = null): string
    {
        $kg = (float) $sale->trade->lines->first()?->qty;

        return $kg > 0 ? (string) __('fat_sales.kilos', ['kg' => Display::quantity($kg), 'rate' => Money::show((int) round($sale->trade->total_paisa / $kg))], $locale) : '';
    }

    public static function place(FatSale $sale, ?string $locale = null): string
    {
        return implode(': ', array_filter([(string) __('fat_sales.places.'.$sale->place, [], $locale), $sale->place_words]));
    }

    /** What to copy into a message to the buyer: only this sale. @param Collection<int, FatSale> $sales */
    public static function message(string $farm, Collection $sales): string
    {
        $t = fn (string $key, array $values = []) => (string) __('fat_sales.message.'.$key, $values);
        $sums = self::sums($sales);
        $first = $sales->first();
        $keep = $sales->first(fn (FatSale $s) => $s->stays() && $s->keep_until !== null)?->keep_until;

        return implode("\n", array_filter([
            $farm, $t('day', ['day' => Display::date($first->trade->done_on)]),
            ...$sales->map(fn (FatSale $s) => $s->trade->unitRow->asset->name.': '.Money::show($s->trade->total_paisa).(($k = self::kilos($s)) === '' ? '' : ' ('.$k.')'))->all(),
            $sales->count() > 1 ? $t('total', ['sum' => Money::show($sums['price'])]) : null, $sums['advance'] > 0 ? $t('advance', ['sum' => Money::show($sums['advance'])]) : null, $sums['paid'] > 0 ? $t('paid', ['sum' => Money::show($sums['paid'])]) : null,
            $sums['due'] > 0 ? $t('due', ['sum' => Money::show($sums['due'])]) : $t('all_paid'), $keep === null ? null : $t('keep', ['day' => Display::date($keep)]),
        ]));
    }
}
