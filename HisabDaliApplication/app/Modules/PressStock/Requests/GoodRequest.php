<?php

namespace App\Modules\PressStock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressStock\Models\PressGood;
use App\Support\FieldRules;

/** M46.04 Ink, a plate or a chemical: a name with its unit, or an item that is there already. Added by hand (batch 29). */
class GoodRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['low'];
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', ...FieldRules::oneOf(PressGood::KINDS)],
            'item_id' => ['nullable', 'uuid'],
            'name' => ['nullable', 'required_without:item_id', ...FieldRules::shortText(120)],
            'unit' => ['nullable', 'required_without:item_id', ...FieldRules::oneOf((array) PressSettings::get('goods_units'))],
            'low' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'],
        ];
    }

    public function messages(): array
    {
        return ['name.required_without' => __('press_stock.errors.name'), 'unit.required_without' => __('press_stock.errors.unit')];
    }

    public function attributes(): array
    {
        return (array) __('press_stock.fields');
    }
}
