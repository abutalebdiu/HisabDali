<?php

namespace App\Modules\FatCattle\Requests;

use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\FatCattle\Support\Tape;
use App\Support\FieldRules;

/** M59.01, M59.03 One weight on a form: kilos, or girth and length by tape in inches or centimetres. Added by hand (batch 36). */
trait WeighFields
{
    public const UNITS = ['inch', 'cm'];

    /** @return array<string, mixed> rules for "<prefix>kg" and the others */
    private function weighRules(string $prefix = ''): array
    {
        $tape = ['nullable', 'numeric', 'decimal:0,2', 'min:1', 'max:'.(int) round((int) FatSettings::get('inch_max') * ($this->input('unit') === 'cm' ? (float) FatSettings::get('inch') : 1))];

        return [
            $prefix.'kg' => ['nullable', 'numeric', 'decimal:0,2', 'min:1', 'max:'.(int) FatSettings::get('kg_max')],
            $prefix.'how' => ['nullable', ...FieldRules::oneOf(['scale', 'eye'])],
            $prefix.'girth' => $tape,
            $prefix.'length' => $tape,
        ];
    }

    /** Without kilos the tape needs both lengths, and only cattle are worked out. @param array<string, mixed> $row @return array{0: string, 1: string}|null field and words */
    private function tapeWrong(array $row, string $kind): ?array
    {
        if (filled($row['kg'] ?? null) || (blank($row['girth'] ?? null) && blank($row['length'] ?? null))) {
            return null;
        }
        if (! Tape::fits($kind)) {
            return ['kg', (string) __('fat_weights.errors.tape_kind')];
        }

        return blank($row['girth'] ?? null) || blank($row['length'] ?? null) ? [blank($row['girth'] ?? null) ? 'girth' : 'length', (string) __('fat_weights.errors.tape_both')] : null;
    }

    private function unit(): string
    {
        return $this->input('unit') === 'cm' ? 'cm' : 'inch';
    }
}
