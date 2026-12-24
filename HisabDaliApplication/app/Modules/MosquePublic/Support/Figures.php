<?php

namespace App\Modules\MosquePublic\Support;

use App\Models\Business;
use App\Modules\Breaches\Support\MobileText;
use App\Modules\Funds\Support\FundReport;
use App\Modules\Ledger\Support\Money;

/**
 * M48.06 The sums of a month as they are kept with a version: what was there,
 * came in and went out by heading, and what is left, for the whole and by
 * fund. From FundReport (money only; pay is one line without a person), in
 * paisa, with the names of headings and funds as they were called that day in
 * both languages. No person, no voucher and no id is in it. Added by hand
 * (batch 30).
 */
final class Figures
{
    /**
     * @return array{opening: int, closing: int, in_total: int, out_total: int, in: list<array{bn: string, en: string, paisa: int}>, out: list<array{bn: string, en: string, paisa: int}>, funds: list<array{bn: string, en: string, opening: int, in: int, out: int, moved_in: int, moved_out: int, closing: int}>}
     */
    public static function read(Business $business, string $ym): array
    {
        $rows = [];

        foreach (['bn', 'en'] as $locale) {
            $rows[$locale] = self::in($locale, fn () => FundReport::month($business, Months::first($ym), Months::last($ym)));
        }

        return self::build($rows['bn'], $rows['en']);
    }

    /**
     * @param  list<array<string, mixed>>  $bn  what FundReport::month gives in Bangla
     * @param  list<array<string, mixed>>  $en  the same in English
     * @return array<string, mixed>
     */
    public static function build(array $bn, array $en): array
    {
        $names = [];

        foreach ($en as $row) {
            foreach (['in', 'out'] as $side) {
                foreach ($row[$side] as $head) {
                    $names[$side][$head['key']] = $head['name'];
                }
            }
        }

        $out = ['opening' => 0, 'closing' => 0, 'in_total' => 0, 'out_total' => 0, 'in' => [], 'out' => [], 'funds' => []];
        $heads = ['in' => [], 'out' => []];

        foreach ($bn as $i => $row) {
            $sum = ['in' => 0, 'out' => 0];

            foreach (['in', 'out'] as $side) {
                foreach ($row[$side] as $head) {
                    self::add($heads[$side], (string) $head['key'], (string) $head['name'], (string) ($names[$side][$head['key']] ?? $head['name']), (int) $head['paisa']);
                    $sum[$side] += (int) $head['paisa'];
                }
            }

            // Whatever has no heading is said too: what is written must add up to the last taka.
            $gap = $row['closing'] - ($row['opening'] + $sum['in'] - $sum['out'] + $row['moved_in'] - $row['moved_out']);

            if ($gap !== 0) {
                $side = $gap > 0 ? 'in' : 'out';
                self::add($heads[$side], 'rest', (string) __('mosque_public.rest', [], 'bn'), (string) __('mosque_public.rest', [], 'en'), abs($gap));
                $sum[$side] += abs($gap);
            }

            $out['opening'] += $row['opening'];
            $out['closing'] += $row['closing'];
            $out['in_total'] += $sum['in'];
            $out['out_total'] += $sum['out'];
            $out['funds'][] = ['bn' => self::plain((string) $row['name']), 'en' => self::plain((string) ($en[$i]['name'] ?? $row['name'])), 'opening' => $row['opening'], 'in' => $sum['in'], 'out' => $sum['out'],
                'moved_in' => $row['moved_in'], 'moved_out' => $row['moved_out'], 'closing' => $row['closing']];
        }

        foreach (['in', 'out'] as $side) {
            $list = array_values(array_filter($heads[$side], fn (array $h) => $h['paisa'] !== 0));
            usort($list, fn (array $a, array $b) => [$b['paisa'], $a['bn']] <=> [$a['paisa'], $b['bn']]);
            $out[$side] = $list;
        }

        return $out;
    }

    /** Do two readings say the same sums? Another name of a heading or a fund is no other sum. */
    public static function same(array $a, array $b): bool
    {
        $bare = fn (array $f) => [$f['opening'], $f['closing'], $f['in_total'], $f['out_total'], self::sums($f['in']), self::sums($f['out']),
            array_map(fn (array $x) => [$x['opening'], $x['in'], $x['out'], $x['moved_in'], $x['moved_out'], $x['closing']], self::byClosing($f['funds']))];

        return $bare($a) === $bare($b);
    }

    /** Is there anything at all in the month? */
    public static function isEmpty(array $figures): bool
    {
        return $figures['opening'] === 0 && $figures['closing'] === 0 && $figures['in'] === [] && $figures['out'] === [];
    }

    /** The name for the language of the page. @param array{bn: string, en: string} $row */
    public static function name(array $row): string
    {
        return (string) (app()->getLocale() === 'en' ? $row['en'] : $row['bn']);
    }

    /** "৳১২,৫০০", with paisa only when there are any, and a minus sign that is never hidden. */
    public static function money(int $paisa): string
    {
        return (string) preg_replace('/\.(?:00|০০)$/u', '', Money::signed($paisa));
    }

    /** @param array<string, array{bn: string, en: string, paisa: int}> $heads */
    private static function add(array &$heads, string $key, string $bn, string $en, int $paisa): void
    {
        $heads[$key] = ['bn' => self::plain($bn), 'en' => self::plain($en), 'paisa' => ($heads[$key]['paisa'] ?? 0) + $paisa];
    }

    /** Somebody may have typed a mobile into the name of a heading or a fund. */
    private static function plain(string $name): string
    {
        return MobileText::has($name) ? DonorList::clean($name) : $name;
    }

    /** @return list<int> */
    private static function sums(array $heads): array
    {
        $sums = array_map(intval(...), array_column($heads, 'paisa'));
        rsort($sums);

        return $sums;
    }

    /** The order of the funds can be changed on their page. @return list<array<string, mixed>> */
    private static function byClosing(array $funds): array
    {
        // A fund in which nothing stands or moved comes and goes without a word.
        $funds = array_values(array_filter($funds, fn (array $x) => array_filter([$x['opening'], $x['in'], $x['out'], $x['moved_in'], $x['moved_out'], $x['closing']]) !== []));
        usort($funds, fn (array $a, array $b) => [$a['closing'], $a['opening'], $a['in'], $a['out'], $a['moved_in']] <=> [$b['closing'], $b['opening'], $b['in'], $b['out'], $b['moved_in']]);

        return $funds;
    }

    private static function in(string $locale, \Closure $do): mixed
    {
        $was = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $do();
        } finally {
            app()->setLocale($was);
        }
    }
}
