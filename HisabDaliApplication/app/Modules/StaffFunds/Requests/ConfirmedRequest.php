<?php

namespace App\Modules\StaffFunds\Requests;

use App\Http\Requests\FormRequest;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M79.10 Who looked at the figures of a tax year, and when; both empty takes it back. Added by hand (batch 26). */
class ConfirmedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['confirmed_by'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('confirmed_on')) && $this->merge(['confirmed_on' => trim((string) BanglaInput::digits($this->input('confirmed_on')))]);
    }

    public function rules(): array
    {
        return ['confirmed_by' => ['nullable', 'required_with:confirmed_on', 'min:3', ...FieldRules::shortText(120)], 'confirmed_on' => ['nullable', 'required_with:confirmed_by', ...FieldRules::businessDate()]];
    }

    public function attributes(): array
    {
        return ['confirmed_by' => __('staff_funds.fields.confirmed_by'), 'confirmed_on' => __('staff_funds.fields.confirmed_on')];
    }
}
