<?php

namespace App\Modules\VehicleIncidents\Requests;

use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use App\Support\FieldRules;

/** M37.06 A cost of an incident, paid now or due to somebody. Added by hand (batch 24). */
class IncidentCostRequest extends IncidentMoneyRequest
{
    protected function box(): string
    {
        return 'cost';
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['cost_over' => $this->boolean('cost_over')]);
    }

    public function rules(): array
    {
        $due = $this->input('cost_pay') === 'due';

        return parent::rules() + [
            'cost_what' => ['required', ...FieldRules::oneOf(VehicleIncidentMoney::COSTS)],
            'cost_pay' => ['required', ...FieldRules::oneOf(['now', 'due'])],
            'cost_account_id' => $due ? ['exclude'] : $this->account(),
            'cost_party_id' => $this->party($due),
            'cost_over' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['cost_party_id.required' => __('vehicle_incidents.errors.due_party')];
    }
}
