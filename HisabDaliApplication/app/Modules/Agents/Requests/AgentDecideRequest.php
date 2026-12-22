<?php

namespace App\Modules\Agents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Agents\Support\AgentSettings;
use App\Support\FieldRules;

/** M19.05 Refuse, pause, resume or stop an agent; only going on needs no words. Added by hand (batch 17). */
class AgentDecideRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', ...FieldRules::oneOf(['refuse', 'pause', 'resume', 'stop'])],
            'reason' => ['nullable', 'required_unless:decision,resume', 'min:'.(int) ((array) AgentSettings::get('reason'))[0], ...FieldRules::shortText(500)],
        ];
    }

    public function messages(): array
    {
        return ['reason.required_unless' => __('agents.errors.reason')];
    }

    public function attributes(): array
    {
        return ['decision' => __('agents.admin.decision'), 'reason' => __('agents.fields.reason')];
    }
}
