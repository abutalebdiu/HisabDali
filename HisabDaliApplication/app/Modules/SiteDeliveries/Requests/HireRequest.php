<?php

namespace App\Modules\SiteDeliveries\Requests;

use App\Http\Requests\FormRequest;

/** M64.03 The hire of a vehicle, written after the delivery. Added by hand (batch 38). */
class HireRequest extends FormRequest
{
    use VehicleRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['hire', 'charge'];
    }

    protected function textFields(): array
    {
        return ['hire_party_name', 'over', 'override_reason'];
    }

    public function rules(): array
    {
        return $this->hireRules(needed: true);
    }
}
