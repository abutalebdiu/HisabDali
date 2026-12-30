<?php

namespace App\Modules\Locations\Support\Import;

use App\Support\BanglaInput;
use App\Support\Display;
use Generator;

/**
 * M03.05 Reads a CSV file of places row by row, so that a big file never
 * stands in memory. UTF-8 with or without Excel's mark, any line ends, with
 * comma, semicolon or tab between the cells; the columns in any order. The
 * file is only read, never run. Added by hand (batch 50).
 */
final class PlaceFile
{
    /** Bytes a row may have. A longer one is no list of places: a quote that is never closed, or a file made to fill the memory. */
    private const LONGEST = 65536;

    /** @var array<string, int> column => place in a row */
    private array $at = [];

    /** @var list<string> columns nobody reads */
    public array $ignored = [];

    private string $separator = ',';

    public function __construct(private readonly string $path)
    {
        $handle = $this->open();
        $first = $line = fgets($handle, self::LONGEST + 1);

        while ($line !== false) {
            if (strlen($line) >= self::LONGEST) {
                fclose($handle);

                throw ImportException::of('line_long');
            }

            $line = fgets($handle, self::LONGEST + 1);
        }

        fclose($handle);

        if ($first === false || trim($first) === '') {
            throw ImportException::of('no_rows');
        }

        if (str_starts_with($first, "\xFF\xFE") || str_starts_with($first, "\xFE\xFF") || ! mb_check_encoding($first, 'UTF-8')) {
            throw ImportException::of('encoding');
        }

        $counts = [];
        foreach ([',', ';', "\t"] as $mark) {
            $counts[$mark] = substr_count($first, $mark);
        }
        arsort($counts);
        $this->separator = (string) array_key_first($counts);

        foreach (str_getcsv(self::bare($first), $this->separator, '"', '') as $i => $name) {
            $name = mb_strtolower(trim((string) $name));

            if ($name === '') {
                continue;
            }

            if (! in_array($name, ImportLevels::COLUMNS, true)) {
                $this->ignored[] = mb_substr($name, 0, 60);
            } elseif (isset($this->at[$name])) {
                throw ImportException::of('column_twice', ['column' => $name]);
            } else {
                $this->at[$name] = $i;
            }
        }

        if ($missing = array_diff(['type', 'name_bn'], array_keys($this->at))) {
            throw ImportException::of('columns', ['columns' => implode(', ', $missing)]);
        }
    }

    public function has(string $column): bool
    {
        return isset($this->at[$column]);
    }

    /** How many rows with something in them there are; stops after $max + 1. */
    public function count(int $max): int
    {
        $n = 0;

        foreach ($this->raw() as $cells) {
            if (++$n > $max) {
                break;
            }
        }

        return $n;
    }

    /**
     * Row number in the file => the cells by column, cleaned: digits of codes,
     * points and dates in English, spaces and letters made one way.
     *
     * @return Generator<int, array<string, string>>
     */
    public function rows(): Generator
    {
        foreach ($this->raw() as $no => $cells) {
            $row = [];

            foreach (ImportLevels::COLUMNS as $column) {
                $value = isset($this->at[$column]) ? (string) ($cells[$this->at[$column]] ?? '') : '';
                $row[$column] = match ($column) {
                    'name_bn', 'parent_name_bn' => Display::digits(self::text($value), 'bn'),
                    'type' => mb_strtolower(trim($value)),
                    'police' => mb_strtoupper(trim($value)),
                    default => trim((string) BanglaInput::digits(self::text($value))),
                };
            }

            yield $no => $row;
        }
    }

    /** @return Generator<int, list<string>> */
    private function raw(): Generator
    {
        $handle = $this->open();
        $no = 0;

        try {
            while (($cells = fgetcsv($handle, 0, $this->separator, '"', '')) !== false) {
                if (++$no === 1 || $cells === [null] || trim(implode('', $cells)) === '') {
                    continue;
                }

                $row = implode('', $cells);

                if (strlen($row) > self::LONGEST) {
                    throw ImportException::of('line_long');
                }

                // A file of another kind holds zero bytes, and the database takes none.
                if (! mb_check_encoding($row, 'UTF-8') || str_contains($row, "\0")) {
                    throw ImportException::of('encoding');
                }

                yield $no => $cells;
            }
        } finally {
            fclose($handle);
        }
    }

    /** @return resource */
    private function open()
    {
        $handle = is_file($this->path) ? @fopen($this->path, 'rb') : false;

        return $handle !== false ? $handle : throw ImportException::of('file_gone');
    }

    private static function bare(string $line): string
    {
        return rtrim(str_starts_with($line, "\xEF\xBB\xBF") ? substr($line, 3) : $line, "\r\n");
    }

    private static function text(string $value): string
    {
        return trim((string) BanglaInput::text($value));
    }
}
