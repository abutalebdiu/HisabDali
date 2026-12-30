<?php

namespace App\Modules\GarageMechanics\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageMechanics\Models\GarageCommissionRule;
use App\Modules\GarageMechanics\Support\MechanicSettings;
use App\Support\FieldRules;

/** M84.04 A rule of commission: the owner chooses the way and types the figure. Added by hand (batch 47). */
class GarageCommissionRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['percent', 'each', 'starts_on'];
    }

    public function rules(): array
    {
        return [
            'mechanic_id' => ['nullable', 'string', 'uuid'],
            'basis' => ['required', ...FieldRules::oneOf(GarageCommissionRule::BASES)],
            'percent' => ['nullable', 'exclude_unless:basis,percent', 'required_if:basis,percent', 'numeric', 'decimal:0,2', 'gt:0', 'max:100'],
            'each' => ['nullable', 'exclude_unless:basis,fixed', 'required_if:basis,fixed', ...FieldRules::moneyOrZero(), 'gt:0', 'max:'.MechanicSettings::get('fixed_max')],
            'free_counts' => ['nullable', 'boolean'],
            'starts_on' => ['required', ...FieldRules::planDate()],
        ];
    }

    public function messages(): array
    {
        return ['percent.required_if' => __('garage_commission.errors.figure'), 'each.required_if' => __('garage_commission.errors.figure')];
    }

    public function attributes(): array
    {
        return (array) __('garage_commission.fields');
    }
}
