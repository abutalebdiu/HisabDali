<?php

namespace App\Modules\SmallGoods\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BookGoods\Support\BookSettings;
use App\Modules\SmallGoods\Support\SmallSheet;
use App\Support\BanglaInput;

/**
 * M66.02 The sheet of many goods: only its shape is checked here, each row by
 * SmallSheet, so that one bad row does not hold up the rest. Written by hand
 * (batch 39).
 */
class SmallSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rows = [];

        foreach (is_array($this->input('rows')) ? $this->input('rows') : [] as $row) {
            $row = is_array($row) ? $row : [];
            $clean = [];

            foreach (SmallSheet::FIELDS as $key) {
                $value = is_scalar($row[$key] ?? null) ? trim((string) $row[$key]) : '';
                $value = in_array($key, ['pieces', 'buy', 'sell', 'qty'], true) ? BanglaInput::number($value) : ($key === 'code' ? BanglaInput::digits($value) : BanglaInput::text($value));
                $clean[$key] = (string) $value;
            }

            $rows[] = $clean;
        }

        $this->merge(['rows' => $rows]);
    }

    public function rules(): array
    {
        return ['rows' => ['required', 'array', 'max:'.BookSettings::get('sheet_rows') * 3], 'rows.*' => ['array']];
    }

    public function messages(): array
    {
        return ['rows.required' => __('small_goods.errors.empty')];
    }

    /** Rows in which something was typed: a kind and a unit are chosen before. @return list<array<string, string>> */
    public function typed(): array
    {
        return array_values(array_filter($this->input('rows'), fn (array $r) => implode('', array_diff_key($r, ['kind' => 1, 'unit' => 1])) !== ''));
    }
}
