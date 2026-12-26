<?php

namespace App\Modules\DairyCows\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M58.01 A calf born on the farm: mother, day, female or male. Added by hand (batch 35). */
class CalfRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['birth_kg'];
    }

    protected function textFields(): array
    {
        return ['name', 'tag', 'breed', 'colour', 'father', 'notes'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('born_on')) && $this->merge(['born_on' => trim((string) BanglaInput::digits($this->input('born_on')))]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'mother' => ['required', 'uuid'],
            'born_on' => ['required', ...FieldRules::businessDate()],
            'sex' => ['required', ...FieldRules::oneOf(['female', 'male'])],
            'fresh' => ['nullable', 'boolean'],
            'name' => ['nullable', ...FieldRules::shortText(100)],
            'tag' => ['nullable', ...FieldRules::shortText(40)],
            'breed' => ['nullable', ...FieldRules::shortText(80)],
            'colour' => ['nullable', ...FieldRules::shortText(60)],
            'father' => ['nullable', ...FieldRules::shortText(120)],
            'birth_kg' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.1', 'max:200'],
            'notes' => ['nullable', ...FieldRules::longText(500)],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) LivestockSettings::get('photo_kb')],
        ];
    }

    /** @return array<string, mixed> as Cows::calf() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $v['milk'] = (bool) ($v['fresh'] ?? false);
        unset($v['photo'], $v['mother'], $v['fresh']);

        return $v;
    }

    public function attributes(): array
    {
        return ['mother' => __('dairy_cows.fields.mother_unit_id')] + (array) __('dairy_cows.fields');
    }
}
