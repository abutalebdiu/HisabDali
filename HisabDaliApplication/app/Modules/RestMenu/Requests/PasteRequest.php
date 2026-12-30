<?php

namespace App\Modules\RestMenu\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\RestMenu\Models\RestDish;
use App\Modules\RestMenu\Support\MenuSettings;
use App\Support\FieldRules;

/** M82.01 A menu pasted as lines, and what holds for all of them. Added by hand (batch 46). */
class PasteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['half_share'];
    }

    public function rules(): array
    {
        return [
            'text' => ['required', ...FieldRules::longText(30000)],
            'section_id' => ['nullable', 'required_without:section_new', 'uuid'],
            'section_new' => ['nullable', ...FieldRules::shortText(60)],
            'kind' => ['required', ...FieldRules::oneOf([RestDish::COOKED, RestDish::BOUGHT])],
            'unit' => ['required', ...FieldRules::oneOf((array) MenuSettings::get('units'))],
            'half_share' => ['nullable', ...FieldRules::quantity(), 'gt:0', 'max:100'],
            'save' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['section_id.required_without' => __('rest_menu.errors.section')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('rest_menu.fields'));
    }
}
