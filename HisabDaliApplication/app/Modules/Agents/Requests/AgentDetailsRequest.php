<?php

namespace App\Modules\Agents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Agents\Support\AgentSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M19.05 What an agent changes alone: transport, days, hours and the relative to call. Added by hand (batch 17). */
class AgentDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['relative_mobile'];
    }

    protected function textFields(): array
    {
        return ['relative_name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(array_map(BanglaInput::digits(...), $this->only(['from_time', 'to_time'])));
    }

    public function rules(): array
    {
        return [
            'relative_name' => ['required', ...FieldRules::personName()],
            'relative_mobile' => ['required', ...FieldRules::mobile()],
            'transport' => ['required', ...FieldRules::oneOf(array_keys((array) AgentSettings::get('transports')))],
            'days' => ['required', 'array'],
            'days.*' => FieldRules::oneOf(DeliveryAgent::DAYS),
            'from_time' => ['required', 'date_format:H:i'],
            'to_time' => ['required', 'date_format:H:i', 'after:from_time'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('relative_mobile') && (string) $this->input('relative_mobile') === (string) $this->user()?->mobile) {
                $validator->errors()->add('relative_mobile', __('agents.errors.own_mobile'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $data = array_intersect_key($this->validated(), array_flip(['relative_name', 'relative_mobile', 'transport', 'from_time', 'to_time']));

        return $data + ['days' => array_values(array_intersect(DeliveryAgent::DAYS, (array) $this->validated('days')))];
    }

    public function attributes(): array
    {
        return (array) __('agents.fields');
    }
}
