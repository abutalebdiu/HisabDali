<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceProviders\Models\ProviderSkill;
use App\Support\FieldRules;

/** M81.10 What came of a skill check. Added by hand (batch 23). */
class ProviderSkillRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', 'uuid'],
            'how' => ['required', ...FieldRules::oneOf(ProviderSkill::HOW)],
            'result' => ['required', ...FieldRules::oneOf(['0', '1'])],
            'note' => ['nullable', 'required_if:result,0', ...FieldRules::shortText(500)],
        ];
    }

    public function messages(): array
    {
        return ['note.required_if' => __('service_providers.errors.skill_note')];
    }

    public function attributes(): array
    {
        return (array) __('service_provider_checks.fields');
    }
}
