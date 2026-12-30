<?php

namespace App\Modules\MedReturns\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MedReturns\Models\MedReturnLine;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** Validation for M83.04: a paper of medicine given back. Only rows that are ticked count. Added by hand (batch 46). */
class GiveBackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route asks (permission middleware)
    }

    protected function numericFields(): array
    {
        return ['rows.*.qty'];
    }

    protected function textFields(): array
    {
        return ['party_name', 'given_to', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('given_on')) && $this->merge(['given_on' => trim((string) BanglaInput::digits($this->input('given_on')))]);

        if (is_array($this->input('rows'))) {
            $this->merge(['rows' => array_filter($this->input('rows'), fn ($r) => is_array($r) && ! empty($r['on']))]);
        }
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'string', 'uuid'],
            'party_id' => ['nullable', 'string', 'uuid'],
            'party_name' => ['nullable', 'required_without:party_id', ...FieldRules::shortText(100)],
            'given_on' => ['required', ...FieldRules::businessDate()],
            'given_to' => ['nullable', ...FieldRules::shortText(100), function (string $field, mixed $words, \Closure $fail) {
                // Only the name, as the page says: a mobile number belongs in the contact.
                is_string($words) && preg_match('/01[3-9]\d{8}/', (string) preg_replace('/[\s\-]+/', '', (string) BanglaInput::digits($words))) === 1 && $fail(__('med_returns.help.given_to'));
            }],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'rows' => ['required', 'array', 'max:100'],
            'rows.*.lot_id' => ['required', 'string', 'uuid'],
            'rows.*.store_id' => ['required', 'string', 'uuid'],
            'rows.*.unit_id' => ['required', 'string', 'uuid'],
            'rows.*.qty' => ['required', ...FieldRules::quantity(), 'gt:0'],
            'rows.*.why' => ['required', ...FieldRules::oneOf(MedReturnLine::WHY)],
        ];
    }

    public function messages(): array
    {
        return ['rows.required' => __('med_returns.errors.nothing'), 'party_name.required_without' => __('med_returns.errors.party')];
    }

    public function attributes(): array
    {
        return (array) __('med_returns.fields') + ['rows.*.qty' => __('med_returns.fields.qty'), 'rows.*.why' => __('med_returns.fields.why'), 'rows.*.unit_id' => __('med_returns.fields.unit_id')];
    }
}
