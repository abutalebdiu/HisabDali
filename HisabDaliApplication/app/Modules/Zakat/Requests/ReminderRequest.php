<?php

namespace App\Modules\Zakat\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Zakat\Models\ZakatSheet;
use App\Modules\Zakat\Support\ZakatSettings;
use App\Support\FieldRules;

/** M13.19 The day of the reminder, or the button that takes it away. Added by hand (batch 26). */
class ReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', ...FieldRules::oneOf([ZakatSheet::BUSINESS, ZakatSheet::PERSONAL])],
            'off' => ['nullable', 'boolean'],
            'remind_on' => ['nullable', 'required_without:off', ...FieldRules::planDate(), 'after:'.ZakatSettings::today(), 'before:2100-01-01'],
        ];
    }

    public function day(): ?string
    {
        return $this->boolean('off') ? null : $this->validated('remind_on');
    }

    public function attributes(): array
    {
        return (array) __('zakat.fields');
    }

    public function messages(): array
    {
        return ['remind_on.required_without' => __('zakat.errors.remind_on')];
    }
}
