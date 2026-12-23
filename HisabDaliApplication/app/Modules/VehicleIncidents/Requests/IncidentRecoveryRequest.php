<?php

namespace App\Modules\VehicleIncidents\Requests;

use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use App\Support\FieldRules;

/** M37.06 Money that came from an insurer or the other side. Added by hand (batch 24). */
class IncidentRecoveryRequest extends IncidentMoneyRequest
{
    protected function box(): string
    {
        return 'back';
    }

    public function rules(): array
    {
        return parent::rules() + ['back_what' => ['required', ...FieldRules::oneOf(VehicleIncidentMoney::SOURCES)], 'back_account_id' => $this->account(), 'back_party_id' => $this->party(false)];
    }
}
