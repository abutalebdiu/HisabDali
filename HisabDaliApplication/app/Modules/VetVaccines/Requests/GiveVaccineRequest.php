<?php

namespace App\Modules\VetVaccines\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\VetVaccines\Support\SmsRules;
use App\Modules\VetVaccines\Support\Vaccines;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M78.03 A vaccine that was given. Added by hand (batch 45). */
class GiveVaccineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['name', 'lot_word', 'by_name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(array_map(fn ($v) => trim((string) BanglaInput::digits($v)), array_filter($this->only(['given_on', 'next_on']), is_string(...))));
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'], 'animals' => ['required', 'array', 'min:1', 'max:50'], 'animals.*' => ['uuid'],
            'name' => ['nullable', 'required_without:stock', ...FieldRules::shortText(80)], 'stock' => ['nullable', 'string', 'regex:/^(lot|item):[0-9a-f-]{36}$/'],
            'lot_word' => ['nullable', ...FieldRules::shortText(40)], 'given_on' => ['required', ...FieldRules::businessDate()], 'by_name' => ['nullable', ...FieldRules::shortText(80)],
            'next_on' => ['nullable', ...FieldRules::planDate(), 'after:given_on', 'before_or_equal:'.CareWords::after(Vaccines::today(), (int) SmsRules::get('next_max_days'), 'day')], 'no_next' => ['nullable', 'boolean'],
            'note' => ['nullable', ...FieldRules::shortText(200)], 'visit_id' => ['nullable', 'uuid'], 'planned' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return ['name.required_without' => __('vet_vaccines.errors.name'), 'next_on.after' => __('vet_vaccines.errors.next_on'), 'animals.required' => __('vet_vaccines.errors.animals')];
    }

    public function attributes(): array
    {
        return (array) __('vet_vaccines.fields');
    }
}
