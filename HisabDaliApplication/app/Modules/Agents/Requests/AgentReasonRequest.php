<?php

namespace App\Modules\Agents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Agents\Support\AgentSettings;
use App\Support\FieldRules;

/** M19.06, M19.07 Why somebody says no; needed unless the page says it may be empty. Added by hand (batch 17). */
class AgentReasonRequest extends FormRequest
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
        [$min, $max] = (array) AgentSettings::get('reason');

        return [
            // Refusing an offer needs no words.
            'reason' => [$this->routeIs('agent.jobs.refuse') ? 'nullable' : 'required', 'min:'.$min, ...FieldRules::shortText($max)],
            'kind' => [$this->routeIs('agent.jobs.bring_back') ? 'required' : 'exclude', ...FieldRules::oneOf(['buyer', 'away'])],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => __('agents.fields.reason'), 'kind' => __('agent_jobs.back_kind')];
    }
}
