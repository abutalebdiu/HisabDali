<?php

namespace App\Modules\InputUse\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\InputUse\Support\InputUseSettings;

/**
 * M06.03 The input section of an activity ("মজুদ থেকে যা দিলেন"): up to
 * input_use.max_lines rows of item, quantity, unit, store and lot. Added by
 * hand (batch 8). Empty rows are dropped; the business rules (item kind,
 * unit factor, own crop as seed, stock) are checked by InputUses. Amounts,
 * rates and totals are never taken from the form (FR-M06.03-03).
 */
class InputUseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['inputs.*.qty'];
    }

    public function rules(): array
    {
        $max = (int) InputUseSettings::get('max_lines') + (int) InputUseSettings::get('blank_rows');

        return [
            'inputs' => ['nullable', 'array', 'max:'.$max],
            'inputs.*.item_id' => ['nullable', 'uuid'],
            'inputs.*.qty' => ['nullable', 'numeric', 'gt:0', 'max:99999999999.999', 'decimal:0,3'],
            'inputs.*.unit_id' => ['nullable', 'uuid'],
            'inputs.*.stock_location_id' => ['nullable', 'uuid'],
            'inputs.*.lot_id' => ['nullable', 'uuid'],
            'confirm_expired' => ['nullable', 'boolean'],
            'amount' => ['prohibited'],
            'rate' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'total' => ['prohibited'],
            'inputs.*.amount' => ['prohibited'],
            'inputs.*.rate' => ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return [
            'inputs.*.item_id' => __('input_uses.fields.item_id'),
            'inputs.*.qty' => __('input_uses.fields.qty'),
            'inputs.*.unit_id' => __('input_uses.fields.unit_id'),
            'inputs.*.stock_location_id' => __('input_uses.fields.stock_location_id'),
            'inputs.*.lot_id' => __('input_uses.fields.lot_id'),
        ];
    }

    /** The filled rows, each with the form-wide expired-lot confirmation. */
    public function rows(): array
    {
        $confirm = (bool) $this->boolean('confirm_expired');

        return array_values(array_map(
            fn (array $row) => $row + ['confirm_expired' => $confirm],
            array_filter((array) ($this->validated()['inputs'] ?? []), fn ($row) => is_array($row) && (filled($row['item_id'] ?? null) || filled($row['qty'] ?? null))),
        ));
    }
}
