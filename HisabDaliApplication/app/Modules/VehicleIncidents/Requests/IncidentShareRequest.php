<?php

namespace App\Modules\VehicleIncidents\Requests;

use App\Modules\VehicleIncidents\Support\IncidentSettings;
use App\Support\FieldRules;

/** M37.06 The driver's part, always with a reason that he can read. Added by hand (batch 24). */
class IncidentShareRequest extends IncidentMoneyRequest
{
    protected function box(): string
    {
        return 'share';
    }

    public function rules(): array
    {
        return ['share_note' => ['required', ...FieldRules::shortText(200), 'min:'.(int) IncidentSettings::get('reason_min')]] + parent::rules();
    }
}
