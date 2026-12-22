<?php

namespace App\Modules\Imports\Support;

use App\Support\BanglaInput;
use SimpleXMLElement;
use ZipArchive;

/**
 * M26.10 Reads the first sheet of an uploaded .csv or .xlsx into a header
 * row and data rows of plain strings. Added by hand.
 *
 * The file is untrusted data: it is only read, never included or run.
 *
 *  - CSV: UTF-8 (a BOM is dropped); ANSI or other encodings are refused
 *    (wrong_encoding, §7.10 edge case "UTF-8 এ save করুন"). The separator is
 *    the one of comma, semicolon or tab found most in the header line.
 *  - XLSX: read with ZipArchive and SimpleXML (no spreadsheet library):
 *    the first sheet of xl/workbook.xml, shared strings, inline strings;
 *    a formula cell gives its saved value (BR-M26.10-03), never the formula.
 *    A part larger than xlsx_max_part_bytes, or with a DOCTYPE, is refused.
 *
 * The first non-empty row is the header. Fully empty rows are skipped; each
 * data row keeps its row number in the file (the header is usually row 1).
 * More than max_rows data rows is refused before the rows are kept
 * (core.validation.max, §7.10 edge case).
 */
final class SheetReader
{
    /** The kind of the file being read; null = the common limits. */
    private static ?string $kind = null;

    /**
     * @param  ?string  $kind  the import's kind, for its own limits (imports.kinds.<kind>.max_rows, max_cell_chars; batch 12)
     * @return array{headers: list<string>, rows: list<array{row_no: int, cells: list<string>}>}
     */
    public static function read(string $path, string $extension, ?string $kind = null): array
    {
        $extension = strtolower($extension);
        self::$kind = $kind;

        $raw = match ($extension) {
            'csv', 'txt' => self::csvRows($path),
            'xlsx' => self::xlsxRows($path),
            default => throw new ImportException('bad_type', __('imports.errors.bad_type')),
        };

        return self::shape($raw);
    }

    /**
     * Every row that is not empty, cleaned and with its row number, without looking for a header: a bank statement has
     * lines of its own above the table (M13.16, batch 15).
     *
     * @return array<int, list<string>>
     */
    public static function raw(string $path, string $extension, int $maxRows): array
    {
        $extension = strtolower($extension);
        self::$kind = null;
        $out = [];

        $raw = match ($extension) {
            'csv', 'txt' => self::csvRows($path),
            'xlsx' => self::xlsxRows($path),
            default => throw new ImportException('bad_type', __('imports.errors.bad_type')),
        };

        foreach ($raw as $rowNo => $cells) {
            $cells = array_slice(array_map(fn ($c) => self::clean($c), $cells), 0, (int) ImportSettings::get('max_columns'));

            if (self::blank($cells)) {
                continue;
            }

            if (count($out) >= $maxRows) {
                throw new ImportException('too_many_rows', __('validation.max.numeric', ['attribute' => __('imports.rows_word'), 'max' => $maxRows]));
            }

            $out[(int) $rowNo] = array_values($cells);
        }

        return $out === [] ? throw new ImportException('no_rows', __('imports.errors.no_rows')) : $out;
    }

    /**
     * Header and data rows from raw rows (row number => cells).
     *
     * @param  iterable<int, list<string>>  $raw
     * @return array{headers: list<string>, rows: list<array{row_no: int, cells: list<string>}>}
     */
    private static function shape(iterable $raw): array
    {
        $maxRows = ImportSettings::limit('max_rows', self::$kind);
        $maxCols = (int) ImportSettings::get('max_columns');
        $headers = null;
        $rows = [];

        foreach ($raw as $rowNo => $cells) {
            $cells = array_map(fn ($c) => self::clean($c), $cells);

            if (self::blank($cells)) {
                continue;
            }

            if ($headers === null) {
                while ($cells !== [] && end($cells) === '') {
                    array_pop($cells);
                }
                if (count($cells) > $maxCols) {
                    throw new ImportException('too_many_columns', __('imports.errors.too_many_columns', ['max' => $maxCols]));
                }
                $headers = $cells;

                continue;
            }

            if (count($rows) >= $maxRows) {
                throw new ImportException('too_many_rows', __('validation.max.numeric', ['attribute' => __('imports.rows_word'), 'max' => $maxRows]));
            }

            $rows[] = ['row_no' => (int) $rowNo, 'cells' => array_slice(array_pad($cells, count($headers), ''), 0, max(count($headers), 1))];
        }

        if ($headers === null || $headers === []) {
            throw new ImportException('no_header', __('imports.errors.no_header'));
        }

        if ($rows === []) {
            throw new ImportException('no_rows', __('imports.errors.no_rows'));
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /** @return \Generator<int, list<string>> */
    private static function csvRows(string $path): \Generator
    {
        $content = @file_get_contents($path);

        if ($content === false) {
            throw new ImportException('unreadable', __('imports.errors.unreadable'));
        }

        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        } elseif (str_starts_with($content, "\xFF\xFE") || str_starts_with($content, "\xFE\xFF")) {
            throw new ImportException('wrong_encoding', __('imports.errors.wrong_encoding'));
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            throw new ImportException('wrong_encoding', __('imports.errors.wrong_encoding'));
        }

        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = ',';
        $best = substr_count($firstLine, ',');
        foreach ([';', "\t"] as $candidate) {
            if (substr_count($firstLine, $candidate) > $best) {
                $best = substr_count($firstLine, $candidate);
                $delimiter = $candidate;
            }
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);
        unset($content);

        $rowNo = 0;

        try {
            // The file is at most max_kb, and shape() stops at max_rows + 1 data rows.
            while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
                $rowNo++;

                if ($cells === [null]) {
                    continue; // empty line
                }

                yield $rowNo => array_map(fn ($c) => (string) $c, $cells);
            }
        } finally {
            fclose($stream);
        }
    }

    /** @return array<int, list<string>> */
    private static function xlsxRows(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new ImportException('unreadable', __('imports.errors.unreadable'));
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportException('unreadable', __('imports.errors.unreadable'));
        }

        try {
            $sheetPath = self::firstSheetPath($zip);
            $shared = self::sharedStrings($zip);
            $sheet = self::xml($zip, $sheetPath);

            if ($sheet === null) {
                throw new ImportException('unreadable', __('imports.errors.unreadable'));
            }

            $ns = $sheet->getNamespaces(true);
            $main = $ns[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $sheet->registerXPathNamespace('m', $main);

            $rows = [];
            $maxCols = (int) ImportSettings::get('max_columns');
            $limit = ImportSettings::limit('max_rows', self::$kind) + 50;
            $count = 0;

            foreach ($sheet->xpath('//m:sheetData/m:row') ?: [] as $row) {
                $rowNo = (int) self::attr($row, 'r') ?: (array_key_last($rows) ?? 0) + 1;
                $cells = [];
                $next = 0;

                foreach ($row->children($main) as $cell) {
                    if ($cell->getName() !== 'c') {
                        continue;
                    }

                    $ref = self::attr($cell, 'r');
                    $col = $ref !== '' ? self::columnIndex($ref) : $next;
                    $next = $col + 1;

                    if ($col >= $maxCols * 2) {
                        continue; // far-right cells are never part of a header we accept
                    }

                    $cells[$col] = self::cellValue($cell, $main, $shared);
                }

                if ($cells === []) {
                    continue;
                }

                $out = array_fill(0, max(array_keys($cells)) + 1, '');
                foreach ($cells as $i => $v) {
                    $out[$i] = $v;
                }

                $rows[$rowNo] = $out;

                if (++$count > $limit) {
                    break;
                }
            }

            ksort($rows);

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /** Path of the first sheet named in xl/workbook.xml, else xl/worksheets/sheet1.xml. */
    private static function firstSheetPath(ZipArchive $zip): string
    {
        $fallback = 'xl/worksheets/sheet1.xml';
        $workbook = self::xml($zip, 'xl/workbook.xml');
        $rels = self::xml($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbook === null || $rels === null) {
            return $fallback;
        }

        $main = $workbook->getNamespaces(true)[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $workbook->registerXPathNamespace('m', $main);
        $first = ($workbook->xpath('//m:sheets/m:sheet') ?: [])[0] ?? null;

        if ($first === null) {
            return $fallback;
        }

        $rid = (string) ($first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '');

        foreach ($rels->children() as $rel) {
            if (self::attr($rel, 'Id') === $rid) {
                $target = ltrim(str_replace('\\', '/', self::attr($rel, 'Target')), '/');
                $target = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;

                // Only a worksheet inside the package; never a path that climbs out.
                return str_contains($target, '..') ? $fallback : $target;
            }
        }

        return $fallback;
    }

    /** @return list<string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = self::xml($zip, 'xl/sharedStrings.xml');

        if ($xml === null) {
            return [];
        }

        $main = $xml->getNamespaces(true)[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $out = [];

        foreach ($xml->children($main) as $si) {
            $out[] = self::richText($si, $main);
        }

        return $out;
    }

    private static function cellValue(SimpleXMLElement $cell, string $main, array $shared): string
    {
        $type = self::attr($cell, 't') ?: 'n';
        $c = $cell->children($main);

        return match ($type) {
            's' => $shared[(int) (string) $c->v] ?? '',
            'inlineStr' => isset($c->is) ? self::richText($c->is, $main) : '',
            'str' => (string) $c->v, // a formula's saved text (BR-M26.10-03)
            'b' => ((string) $c->v) === '1' ? '1' : '0',
            'e' => '',
            default => self::number((string) $c->v), // numbers, and a formula's saved number
        };
    }

    /** Text of <si> or <is>: a plain <t>, or the <t> of every run. */
    private static function richText(SimpleXMLElement $node, string $main): string
    {
        $c = $node->children($main);

        if (isset($c->t)) {
            return (string) $c->t;
        }

        $text = '';
        foreach ($c->r as $run) {
            $text .= (string) $run->children($main)->t;
        }

        return $text;
    }

    /** "12.300000000000001" (how Excel saves 12.3) back to "12.3"; whole and short numbers stay. */
    private static function number(string $value): string
    {
        $value = trim($value);

        if ($value === '' || ! is_numeric($value)) {
            return $value;
        }

        if (preg_match('/^-?\d+(\.\d{1,6})?$/', $value)) {
            return $value;
        }

        $rounded = rtrim(rtrim(number_format(round((float) $value, 6), 6, '.', ''), '0'), '.');

        return $rounded === '-0' ? '0' : $rounded;
    }

    /** An attribute without a namespace (array access does not see it on a namespaced child). */
    private static function attr(SimpleXMLElement $node, string $name): string
    {
        return (string) ($node->attributes()->{$name} ?? '');
    }

    /** "C12" → 2 (zero-based). */
    private static function columnIndex(string $ref): int
    {
        preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
        $letters = $m[1] ?? 'A';
        $n = 0;

        foreach (str_split($letters) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }

    /** One part of the package as XML, with the size and DOCTYPE guards. */
    private static function xml(ZipArchive $zip, string $name): ?SimpleXMLElement
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            return null;
        }

        if ((int) $stat['size'] > (int) ImportSettings::get('xlsx_max_part_bytes')) {
            throw new ImportException('too_large', __('imports.errors.too_large', ['max' => (int) ImportSettings::get('max_kb')]));
        }

        $content = $zip->getFromName($name);

        if ($content === false || $content === '') {
            return null;
        }

        if (stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false) {
            throw new ImportException('unreadable', __('imports.errors.unreadable'));
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $xml === false ? null : $xml;
    }

    private static function clean(mixed $value): string
    {
        $value = str_replace(["\r\n", "\r", "\n"], ' ', (string) $value);
        $value = (string) BanglaInput::text($value);

        return mb_substr($value, 0, ImportSettings::limit('max_cell_chars', self::$kind));
    }

    /** @param  list<string>  $cells */
    private static function blank(array $cells): bool
    {
        foreach ($cells as $c) {
            if ($c !== '') {
                return false;
            }
        }

        return true;
    }
}
