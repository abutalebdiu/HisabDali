<?php

namespace App\Modules\CoreReports\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Carbon\Carbon;

/**
 * Display strings for the M23.02 reports (BR-M23.06-04 rule 9): Bangla
 * digits on Bangla pages, a minus sign that is never hidden (return and
 * reversal rows), and the rule that money columns leave the row entirely
 * when the reader may not see money (FR-M23.06-07). Added by hand.
 */
final class Fmt
{
    /** Paisa → "৳১,২৫০.৫০" or "−৳১,২৫০.৫০"; null → "—". */
    public static function money(?int $paisa): string
    {
        return $paisa === null ? '—' : Money::signed($paisa);
    }

    /** Thousandths of a base unit → "৯৮০" / "−২০০", with the unit symbol when given. */
    public static function qty(?int $milli, string $unit = ''): string
    {
        if ($milli === null) {
            return '—';
        }

        $text = Display::quantity(Num::format($milli, Num::QTY));

        return trim(str_replace('-', '−', $text).' '.$unit);
    }

    /** Ten-thousandths of a taka → "১৫.২৪০০"; null → "—". */
    public static function rate(?int $rate4): string
    {
        return $rate4 === null ? '—' : Display::number(Num::format($rate4, Num::RATE));
    }

    public static function date(?string $ymd): string
    {
        return $ymd ? Display::date(Carbon::parse($ymd)) : '';
    }

    /** "2026-12" → "ডিসেম্বর ২০২৬" / "December 2026". */
    public static function month(string $ym): string
    {
        return Display::digits(Carbon::parse($ym.'-01')->locale(app()->getLocale())->translatedFormat('F Y'));
    }

    public static function count(int $n): string
    {
        return Display::digits((string) $n);
    }

    /**
     * Columns the reader may see: money columns are dropped when $money is false.
     *
     * @param  list<array{key: string, label: string, money?: bool, align?: string}>  $columns
     * @return list<array{key: string, label: string, money: bool, align: string}>
     */
    public static function columns(array $columns, bool $money): array
    {
        $out = [];

        foreach ($columns as $c) {
            $c += ['money' => false, 'align' => 'left'];

            if ($money || ! $c['money']) {
                $out[] = $c;
            }
        }

        return $out;
    }

    /**
     * Keep only the keys of the visible columns (plus "url"), so a money
     * value never reaches the page or the file of a reader without the money
     * permission (the server refuses, it does not merely hide).
     *
     * @param  list<array{key: string}>  $visible
     */
    public static function strip(array $row, array $visible): array
    {
        $keep = array_flip([...array_column($visible, 'key'), 'url']);

        return array_intersect_key($row, $keep);
    }
}
