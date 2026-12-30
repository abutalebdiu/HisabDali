<?php

namespace App\Modules\RestMenu\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\RestMenu\Support\MenuSettings;
use App\Support\FieldRules;

/** M82.01 The small forms of the menu: a section, an item taken in, prices of a section. Which one says the route. Added by hand (batch 46). */
class MenuRowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['sort', 'prices.*'];
    }

    protected function textFields(): array
    {
        return ['name', 'section_new'];
    }

    public function rules(): array
    {
        return match (true) {
            $this->routeIs('*.prices.save') => ['prices' => ['required', 'array', 'max:1000'], 'prices.*' => ['nullable', ...FieldRules::money(), 'max:'.MenuSettings::get('price_max')]],
            $this->routeIs('*.take') => ['item_id' => ['required', 'uuid'], 'section_id' => ['nullable', 'required_without:section_new', 'uuid'], 'section_new' => ['nullable', ...FieldRules::shortText(60)]],
            default => ['name' => ['required', ...FieldRules::shortText(60)], 'kitchen' => ['nullable', 'boolean'], 'sort' => ['nullable', ...FieldRules::count(0, 9999)]],
        };
    }

    public function messages(): array
    {
        return ['section_id.required_without' => __('rest_menu.errors.section')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('rest_menu.fields'));

        return ['name' => $f['section'], 'prices.*' => $f['price']] + $f;
    }
}
