<?php

namespace App\Modules\FishSales\Support;

use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Models\FishSaleRow;
use App\Modules\FishSales\Models\FishSaleSlipRow;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;

/** M85.04 A harvest in the words of the farmer, for lists, papers and the books. Added by hand (batch 47). */
final class FishWords
{
    /** "রুই (বড়)"; "মিশ্র মাছ" when no kind was said. */
    public static function fish(FishSaleRow $row, ?string $locale = null): string
    {
        $name = $row->kind_name ?? (string) __('fish_sales.mixed', [], $locale);

        return $row->grade === null ? $name : $name.' ('.$row->grade.')';
    }

    /** "রুই (বড়) ৪০ কেজি, কাতলা ১২ কেজি". */
    public static function what(FishSale $sale, ?string $locale = null): string
    {
        return $sale->rows->map(fn (FishSaleRow $r) => self::fish($r, $locale).' '.self::kg($r->kg, $locale))->implode(', ');
    }

    /** Ponds of a harvest, each once. Needs rows.batch.unit.asset. */
    public static function ponds(FishSale $sale): string
    {
        return $sale->rows->map(fn (FishSaleRow $r) => Water::name($r->batch))->unique()->implode(', ');
    }

    public static function kg(float $kg, ?string $locale = null): string
    {
        return (string) __('fish_sales.n_kg', ['n' => Display::quantity(round($kg, 3))], $locale);
    }

    /** "৩ মণ ৫ কেজি" beside the kilos; "" below one maund. */
    public static function maund(float $kg, ?string $locale = null): string
    {
        $size = (int) FishSaleSettings::get('maund_kg');
        $maund = intdiv((int) floor($kg), $size);
        $rest = round($kg - $maund * $size, 3);

        return $maund < 1 ? '' : trim((string) __('fish_sales.n_maund', ['n' => Display::number($maund)], $locale).($rest > 0 ? ' '.self::kg($rest, $locale) : ''));
    }

    /** "আনুমানিক ৯৫টি" or "৯৫টি"; "" when nobody knows. */
    public static function pieces(FishSaleRow $row, ?string $locale = null): string
    {
        return $row->pieces === null ? '' : (string) __($row->pieces_estimated ? 'fish_sales.about_pieces' : 'fish_sales.n_pieces', ['n' => Display::number($row->pieces)], $locale);
    }

    /** "কেজি ৳২৪০.০০"; "" when only the sum was said. */
    public static function rate(FishSaleSlipRow $row, ?string $locale = null): string
    {
        return $row->rate_paisa === null || $row->rate_by === 'all' ? '' : (string) __('fish_sales.rate_said.'.$row->rate_by, ['rate' => Money::show($row->rate_paisa)], $locale);
    }
}
