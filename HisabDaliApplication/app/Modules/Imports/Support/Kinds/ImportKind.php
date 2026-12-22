<?php

namespace App\Modules\Imports\Support\Kinds;

use App\Models\Business;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Imports\Support\ImportSettings;
use App\Support\BanglaInput;
use Illuminate\Support\Facades\Validator;

/**
 * M26.10 One kind of import (items, parties, accounts, listings): its columns, the
 * row check (the same rules as the form it replaces, §7.10 table) and the
 * posting. Added by hand.
 *
 * check() gets every row as ['row_no' => n, 'values' => [column => cell
 * text]] and returns, per row number, ['result' => ok|create|error,
 * 'errors' => [['field' => column, 'message' => text]], 'values' =>
 * cleaned values, 'note' => ?text]. post() runs inside the import's
 * transaction with rows that all passed, and returns the ids it made:
 * ['created' => ['items' => [], 'parties' => [], 'vouchers' => [],
 * 'stock_entries' => []], 'records' => [row_no => [type, id]]].
 */
abstract class ImportKind
{
    abstract public function key(): string;

    /** @return array<string, bool> column key => required */
    abstract public function columns(): array;

    /** Columns whose text is a name or other free text (BR-M26.10-03 applies). */
    abstract protected function textColumns(): array;

    /**
     * @param  list<array{row_no: int, values: array<string, string>}>  $rows
     * @return array<int, array{result: string, errors: list<array{field: string, message: string}>, values: array<string, mixed>, note: ?string}>
     */
    abstract public function check(Business $business, Import $import, array $rows): array;

    /**
     * @param  list<ImportRow>  $rows  rows that passed, with their cleaned values
     * @return array{created: array<string, list<string>>, records: array<int, array{0: string, 1: string}>}
     */
    abstract public function post(Business $business, Import $import, array $rows, ?string $userId): array;

    /** May this business bring in this kind now, by the person signed in (batch 12)? The page itself needs core.security.import.create. */
    public function allowed(Business $business): bool
    {
        return true;
    }

    /** Is the rows' stock put in, or taken from, a store chosen on the upload form (batch 12)? */
    public function usesStore(): bool
    {
        return false;
    }

    /** Do the rows need the day of the opening balances (batch 12)? */
    public function usesDate(): bool
    {
        return true;
    }

    /**
     * Take back what post() made that Importer::undo does not know of
     * (batch 12). Runs inside its transaction.
     *
     * @return array<string, list<string>> to keep in imports.created_records
     */
    public function undo(Business $business, Import $import, ?string $userId): array
    {
        return [];
    }

    /** Label of a column in the page language. */
    public function label(string $column, ?string $locale = null): string
    {
        return __('imports.columns.'.$this->key().'.'.$column, [], $locale);
    }

    /** Required column keys. @return list<string> */
    public function required(): array
    {
        return array_keys(array_filter($this->columns()));
    }

    /**
     * Header names that match a column: its label in both languages, its
     * key and the configured aliases, all normalized.
     *
     * @return array<string, list<string>>
     */
    public function headerNames(): array
    {
        $aliases = (array) ImportSettings::get('header_aliases.'.$this->key());
        $out = [];

        foreach (array_keys($this->columns()) as $column) {
            $names = [$column, $this->label($column, 'bn'), $this->label($column, 'en'), ...((array) ($aliases[$column] ?? []))];
            $out[$column] = array_values(array_unique(array_map(fn ($n) => self::normal((string) $n), $names)));
        }

        return $out;
    }

    /** Lower case, digits to ASCII, spaces and marks like "*", ":", "_" removed: for comparing headers and words. */
    public static function normal(string $text): string
    {
        $text = mb_strtolower((string) BanglaInput::digits((string) BanglaInput::text($text)));

        return preg_replace('/[\s*:_\-.()\[\]]+/u', '', $text) ?? $text;
    }

    /**
     * BR-M26.10-03: a text cell is kept as text and never as a formula: a
     * leading apostrophe (Excel's text mark) and any leading "=", "+", "-",
     * "@" are removed, so the value cannot turn into a formula when it is
     * exported again.
     */
    protected function safeText(string $value): string
    {
        $value = (string) BanglaInput::text($value);
        $value = ltrim($value, "'");

        return trim((string) preg_replace('/^[=+\-@\t\r]+/u', '', $value));
    }

    /** Clean the values of one row: text columns made safe, the others trimmed. @return array<string, string> */
    protected function cleanRow(array $values): array
    {
        $text = array_flip($this->textColumns());
        $out = [];

        foreach (array_keys($this->columns()) as $column) {
            $value = (string) ($values[$column] ?? '');
            $out[$column] = isset($text[$column]) ? $this->safeText($value) : trim((string) BanglaInput::text($value));
        }

        return $out;
    }

    /** "১২,৫০০.৫" → "12500.5" (BR-TXT-03); "" stays "". */
    protected function number(string $value): string
    {
        return (string) BanglaInput::number($value);
    }

    /**
     * Run the form rules on one row. @return list<array{field: string, message: string}>
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array<int, mixed>>  $rules
     */
    protected function validate(array $data, array $rules): array
    {
        $names = [];
        foreach (array_keys($rules) as $column) {
            $names[$column] = $this->label($column);
        }

        $validator = Validator::make($data, $rules, [], $names);
        $errors = [];

        foreach ($validator->errors()->messages() as $field => $messages) {
            $errors[] = $this->error($field, (string) $messages[0]);
        }

        return $errors;
    }

    /** One row error: the column, its label in the page language, and the message (MSG-M26.10-01). */
    protected function error(string $field, string $message): array
    {
        $label = array_key_exists($field, $this->columns()) ? $this->label($field) : __('imports.fields.'.$field);

        return ['field' => $field, 'label' => $label, 'message' => $message];
    }

    /** Side word to receive (পাবো, debit) or pay (দেবো, credit); null when not known. */
    protected function side(string $value): ?string
    {
        $value = self::normal($value);

        if ($value === '') {
            return null;
        }

        foreach ((array) ImportSettings::get('side_words') as $side => $words) {
            foreach ((array) $words as $word) {
                if (self::normal((string) $word) === $value) {
                    return (string) $side;
                }
            }
        }

        return null;
    }

    /**
     * Mark rows whose key (a name, a mobile) appears more than once in the
     * file: each such row gets core.validation.unique on that column (§7.10
     * edge case "duplicate in file").
     *
     * @param  array<int, string|null>  $keys  row_no => key (null = not compared)
     * @param  array<int, list<array{field: string, message: string}>>  $errors
     */
    protected function duplicates(array $keys, string $column, array &$errors): void
    {
        $count = array_count_values(array_filter($keys, fn ($k) => $k !== null && $k !== ''));

        foreach ($keys as $rowNo => $key) {
            if ($key !== null && $key !== '' && ($count[$key] ?? 0) > 1) {
                $errors[$rowNo][] = $this->error($column, __('validation.unique', ['attribute' => $this->label($column)]));
            }
        }
    }
}
