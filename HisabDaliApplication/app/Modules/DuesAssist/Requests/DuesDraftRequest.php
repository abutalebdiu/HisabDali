<?php

namespace App\Modules\DuesAssist\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DuesAssist\Support\DuesAssistSettings;
use App\Modules\DuesAssist\Support\DuesMessage;
use App\Support\FieldRules;

/** M36.05 The tone of a draft and what else to say. Added by hand (batch 15). */
class DuesDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['extra'];
    }

    public function rules(): array
    {
        return [
            'tone' => ['required', ...FieldRules::oneOf(DuesMessage::TONES)],
            'extra' => ['nullable', ...FieldRules::shortText((int) DuesAssistSettings::get('extra_chars'))],
            'client_request_id' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('dues_assist.fields');
    }
}
