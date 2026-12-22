<?php

namespace App\Modules\Agents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Agents\Support\AgentSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M19.05 Where an agent works and how much cash and how many jobs they may have. Added by hand (batch 17). */
class AgentApproveRequest extends FormRequest
{
    use ReadsAgentZones;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['cash_limit', 'jobs_limit'];
    }

    protected function textFields(): array
    {
        return ['zones.*.unions'];
    }

    public function rules(): array
    {
        return $this->zoneRules() + ['cash_limit' => ['required', ...FieldRules::count(...AgentSettings::RANGES['cash_limit'])], 'jobs_limit' => ['required', ...FieldRules::count(...AgentSettings::RANGES['jobs_limit'])]];
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkZones($validator)];
    }

    public function attributes(): array
    {
        return $this->zoneNames() + (array) __('agents.fields');
    }
}
