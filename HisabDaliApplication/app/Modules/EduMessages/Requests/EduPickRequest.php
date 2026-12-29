<?php

namespace App\Modules\EduMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EduMessages\Support\MessageSettings;

/** M73.03 Which guardians get an SMS on dues; yes = sent. Added by hand (batch 43). */
class EduPickRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['pick' => ['required', 'array', 'max:'.MessageSettings::get('sms_max')], 'pick.*' => ['uuid'], 'yes' => ['nullable', 'boolean']];
    }

    public function attributes(): array
    {
        return (array) __('edu_messages.fields');
    }

    /** @return list<string> */
    public function picked(): array
    {
        return array_values(array_map(strtolower(...), $this->validated('pick')));
    }
}
