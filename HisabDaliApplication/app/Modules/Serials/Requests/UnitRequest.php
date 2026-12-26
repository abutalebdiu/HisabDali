<?php

namespace App\Modules\Serials\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M63.01 A piece gets another number, is not there, or is there after all: always with a word. Added by hand (batch 38). */
class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route asks for the key
    }

    protected function textFields(): array
    {
        return ['word'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['anyway' => $this->boolean('anyway')]);
    }

    public function rules(): array
    {
        return ['word' => ['required', 'string', 'min:5', ...FieldRules::shortText(200)]] + match (true) {
            $this->routeIs('panel.serials.update') => ['number' => ['required', 'string', 'max:60'], 'number2' => ['nullable', 'string', 'max:60'], 'anyway' => ['boolean']],
            $this->routeIs('panel.serials.gone') => ['kind' => ['required', ...FieldRules::oneOf(['adjust_out', 'damage'])]],
            default => [],
        };
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('serials.fields'));
    }
}
