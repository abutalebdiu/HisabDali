<?php

namespace App\Modules\BankRecon\Support;

use App\Support\BanglaInput;
use Carbon\CarbonImmutable;

/**
 * M13.16 Reads a bank's or wallet's own statement (rows of plain cells from
 * Imports\Support\SheetReader::raw): finds the row with the headings, guesses
 * which column is what, and turns the rows into lines. Every bank writes
 * them in its own way, so the person sees the guess and can change it. Rows
 * that cannot be read are never dropped silently: they come back in "left".
 * Added by hand (batch 15).
 */
final class StatementReader
{
    /** What a column can be. date and one of in, out, amount are needed. */
    public const COLUMNS = ['date', 'details', 'ref', 'in', 'out', 'amount', 'side', 'balance'];

    /**
     * The heading row (its number in the file) and column => position; the first row and nothing when none looks like one.
     *
     * @param  array<int, list<string>>  $rows
     * @return array{row: int, map: array<string, int>}
     */
    public static function guess(array $rows): array
    {
        $best = ['row' => (int) array_key_first($rows), 'map' => []];
        $score = 0;

        foreach (array_slice($rows, 0, (int) ReconSettings::get('header_rows'), true) as $no => $cells) {
            $map = self::mapOf($cells);
            $points = count($map) + (isset($map['date']) ? 2 : 0) + (isset($map['in']) || isset($map['out']) || isset($map['amount']) ? 2 : 0);

            if ($points > $score) {
                [$best, $score] = [['row' => (int) $no, 'map' => $map], $points];
            }
        }

        return $best;
    }

    /** @param list<string> $headers @return array<string, int> */
    public static function mapOf(array $headers): array
    {
        $map = [];

        foreach ($headers as $i => $header) {
            $header = self::plain($header);

            foreach ((array) ReconSettings::get('headers') as $column => $names) {
                if ($header !== '' && ! isset($map[$column]) && in_array($header, array_map(self::plain(...), $names), true)) {
                    $map[$column] = (int) $i;

                    break;
                }
            }
        }

        // Two money columns say more than one with a side.
        if (isset($map['in']) || isset($map['out'])) {
            unset($map['amount'], $map['side']);
        }

        return $map;
    }

    /**
     * @param  array<int, list<string>>  $rows
     * @param  array<string, int>  $map
     * @return array{lines: list<array{date: string, details: ?string, ref: ?string, amount: int, balance: ?int}>, left: list<array{row: int, why: string, text: string}>}
     */
    public static function lines(array $rows, int $headerRow, array $map, string $from, string $to): array
    {
        $lines = [];
        $left = [];

        foreach ($rows as $no => $cells) {
            if ($no <= $headerRow) {
                continue;
            }

            $cell = fn (string $column) => isset($map[$column]) ? trim((string) ($cells[$map[$column]] ?? '')) : '';
            $skip = function (string $why) use (&$left, $no, $cells) {
                $left[] = ['row' => (int) $no, 'why' => $why, 'text' => mb_substr(implode(' | ', array_filter($cells, fn ($c) => trim((string) $c) !== '')), 0, 160)];
            };

            $amount = self::amountOf($cell);

            if (self::isNoLine($cells)) {
                continue;
            }

            $date = self::date($cell('date'));

            if ($date === null && $amount === 0) {
                // The bank's address, a page number, or the details going on over the next row.
                if ($lines !== [] && $cell('details') !== '' && $cell('date') === '' && $cell('balance') === '') {
                    $last = array_key_last($lines);
                    $lines[$last]['details'] = mb_substr(trim($lines[$last]['details'].' '.$cell('details')), 0, 300);
                } elseif ($cell('date') !== '') {
                    $skip('date');
                }

                continue;
            }

            if ($date === null || $amount === null || $amount === 0) {
                $skip($date === null ? 'date' : 'amount');

                continue;
            }

            if ($date < $from || $date > $to) {
                $skip('period');

                continue;
            }

            $lines[] = [
                'date' => $date,
                'details' => mb_substr($cell('details'), 0, 300) ?: null,
                'ref' => mb_substr($cell('ref'), 0, 60) ?: null,
                'amount' => $amount,
                'balance' => $cell('balance') === '' ? null : self::money($cell('balance')),
            ];
        }

        return ['lines' => $lines, 'left' => $left];
    }

    /**
     * "01/12/2026", "1-Dec-26", "2026-12-01 10:22", "০১/১২/২০২৬" or Excel's day number, as Y-m-d; the day comes before the
     * month, as on every statement in Bangladesh.
     */
    public static function date(string $text): ?string
    {
        $text = trim((string) BanglaInput::digits($text));

        if ($text === '') {
            return null;
        }

        if (preg_match('/^\d{5}(\.\d+)?$/', $text) && (int) $text > 30000 && (int) $text < 80000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $text)->toDateString();
        }

        [$y, $m, $d] = match (true) {
            (bool) preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(\D|$)/', $text, $x) => [$x[1], $x[2], $x[3]],
            (bool) preg_match('/^(\d{1,2})[-\/. ](\d{1,2})[-\/. ](\d{4}|\d{2})(\D|$)/', $text, $x) => [$x[3], $x[2], $x[1]],
            (bool) preg_match('/^(\d{1,2})[-\/. ]?([A-Za-z]{3,9})[-\/.,\' ]*(\d{4}|\d{2})(\D|$)/', $text, $x) => [$x[3], self::month($x[2]), $x[1]],
            (bool) preg_match('/^([A-Za-z]{3,9})[-\/. ]+(\d{1,2})[,\s]+(\d{4})(\D|$)/', $text, $x) => [$x[3], self::month($x[1]), $x[2]],
            default => [0, 0, 0],
        };
        $y = (int) $y < 100 && (int) $y > 0 ? 2000 + (int) $y : (int) $y;

        return checkdate((int) $m, (int) $d, max(1, $y)) && $y > 1990 ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
    }

    /** "1,250.50", "(300)", "৳ ১,২৫০", "1250.50 Dr" as signed paisa; null when it is not an amount. */
    public static function money(string $text): ?int
    {
        $text = mb_strtolower(trim((string) BanglaInput::digits($text)));
        $minus = (bool) preg_match('/^\(.*\)$/', $text) || preg_match('/^[^\d]*[-−]/u', $text) || preg_match('/\d\s*-$/', $text) || preg_match('/\bdr\.?$/', $text);
        $text = preg_replace('/(bdt|tk\.?|৳|cr\.?$|dr\.?$|[\s,()+\-−])/u', '', $text);

        if (! preg_match('/^(\d{1,12})(?:\.(\d+))?$/', (string) $text, $x)) {
            return null;
        }

        $part = str_pad(substr($x[2] ?? '', 0, 3), 3, '0');
        $paisa = (int) $x[1] * 100 + intdiv((int) $part + 5, 10);

        return $minus ? -$paisa : $paisa;
    }

    /** Signed paisa of a row: 0 = nothing written, null = not readable. */
    private static function amountOf(callable $cell): ?int
    {
        $read = fn (string $column) => in_array($cell($column), ['', '-', '–', '—'], true) ? 0 : self::money($cell($column));

        $in = $read('in');
        $out = $read('out');

        if ($in === null || $out === null) {
            return null;
        }

        if ($in !== 0 || $out !== 0) {
            // Some banks write the withdrawal with a minus of its own.
            return abs($in) - abs($out);
        }

        $amount = $read('amount');

        if ($amount === null || $amount === 0) {
            return $amount;
        }

        $side = self::plain($cell('side'));

        return match (true) {
            $side === '' => $amount,
            in_array($side, ['dr', 'd', 'debit', 'out', 'ডেবিট'], true) => -abs($amount),
            in_array($side, ['cr', 'c', 'credit', 'in', 'ক্রেডিট', 'জমা'], true) => abs($amount),
            default => null,
        };
    }

    /** "Opening balance", "Total": a row of the bank's own sums. @param list<string> $cells */
    private static function isNoLine(array $cells): bool
    {
        foreach ($cells as $cell) {
            $cell = self::plain((string) $cell);

            foreach ($cell === '' ? [] : (array) ReconSettings::get('not_lines') as $words) {
                if ($cell === $words || str_starts_with($cell, $words.':') || str_starts_with($cell, $words.' :')) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function month(string $name): int
    {
        $i = array_search(strtolower(substr($name, 0, 3)), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);

        return $i === false ? 0 : $i + 1;
    }

    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(trim($text))), " .:\u{00A0}");
    }
}
