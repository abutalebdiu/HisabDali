<?php

namespace App\Modules\GateBook\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GateBook\Support\GateBook;
use App\Support\FieldRules;

/** M50.06 How long lines are kept and whom a visitor may ask. Added by hand (batch 51). */
class GateSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['days'];
    }

    protected function textFields(): array
    {
        return ['ask'];
    }

    public function rules(): array
    {
        return ['days' => ['required', ...FieldRules::count(GateBook::get('days_min'), GateBook::get('days_max'))], 'ask' => ['nullable', ...FieldRules::shortText(100), GateVisitRequest::NO_NUMBER]];
    }

    public function messages(): array
    {
        return ['ask.not_regex' => __('gate_book.errors.number_in_ask')];
    }

    public function attributes(): array
    {
        return (array) __('gate_book.fields');
    }
}
