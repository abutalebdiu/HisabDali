<?php

namespace App\Modules\Agents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Agents\Support\AgentSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M19.05 The switch, time limits, fees and rules of the agent service. Added by hand (batch 17). */
class AgentSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_values(array_diff(array_keys(AgentSettings::RANGES), ['enabled']));
    }

    protected function textFields(): array
    {
        return AgentSettings::TEXTS;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['enabled' => $this->boolean('enabled') ? 1 : 0]);
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], AgentSettings::RANGES)
            + array_fill_keys(AgentSettings::TEXTS, ['required', ...FieldRules::longText((int) AgentSettings::get('rules_max'))]);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            // A longer way never costs less.
            if ($validator->errors()->isEmpty() && ((int) $this->input('fee_union') > (int) $this->input('fee_upazila') || (int) $this->input('fee_upazila') > (int) $this->input('fee_district'))) {
                $validator->errors()->add('fee_district', __('agents.errors.fee_order'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->validated();

        return array_map(intval(...), array_intersect_key($data, AgentSettings::RANGES)) + array_intersect_key($data, array_flip(AgentSettings::TEXTS));
    }

    public function attributes(): array
    {
        return (array) __('agents.settings.fields');
    }
}
