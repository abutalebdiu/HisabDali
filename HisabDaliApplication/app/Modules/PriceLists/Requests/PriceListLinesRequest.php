<?php

namespace App\Modules\PriceLists\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PriceLists\Support\PriceListSettings;
use App\Support\FieldRules;

/**
 * M12.06 The rate editor of one price list: rows of item, unit and rate
 * (taka per that unit). Empty rows are dropped; Bangla digits in rates
 * become English digits before the rules run. The item, unit and
 * duplicate checks are in PriceLists::saveLines. Written by hand (batch 9).
 */
class PriceListLinesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.rate'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $rows = array_values(array_filter((array) $this->input('lines', []),
            fn ($r) => is_array($r) && (filled($r['item_id'] ?? null) || filled($r['rate'] ?? null)) && empty($r['remove'])));

        $this->merge(['lines' => $rows]);
    }

    public function rules(): array
    {
        return [
            'lines' => ['array', 'max:'.(int) PriceListSettings::get('max_lines')],
            'lines.*.item_id' => ['required', 'uuid'],
            'lines.*.unit_id' => ['required', 'uuid'],
            'lines.*.rate' => ['required', ...FieldRules::money()],
        ];
    }

    public function attributes(): array
    {
        return [
            'lines.*.item_id' => __('price_lists.lines.item'),
            'lines.*.unit_id' => __('price_lists.lines.unit'),
            'lines.*.rate' => __('price_lists.lines.rate'),
        ];
    }

    /** @return list<array{item_id: string, unit_id: string, rate: string}> */
    public function rows(): array
    {
        return array_map(fn (array $r) => [
            'item_id' => (string) $r['item_id'],
            'unit_id' => (string) $r['unit_id'],
            'rate' => (string) $r['rate'],
        ], array_values((array) ($this->validated()['lines'] ?? [])));
    }
}
