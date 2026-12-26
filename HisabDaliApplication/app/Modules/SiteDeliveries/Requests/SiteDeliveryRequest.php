<?php

namespace App\Modules\SiteDeliveries\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M64.03 Goods of a sale go to a site (with lines), or the vehicle and day of a delivery are put right. Added by hand (batch 38). */
class SiteDeliveryRequest extends FormRequest
{
    use VehicleRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*', 'hire', 'charge'];
    }

    protected function textFields(): array
    {
        return ['vehicle_number', 'driver_name', 'note', 'hire_party_name', 'over', 'override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->dayDigits();
    }

    public function rules(): array
    {
        return $this->vehicleRules() + ($this->isMethod('PUT') ? [] : $this->hireRules() + [
            'form_key' => ['required', 'uuid'], 'sale' => ['required', 'uuid'], 'site_id' => ['nullable', 'uuid'],
            'lines' => ['required', 'array', 'max:100'], 'lines.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999999.999'],
        ]);
    }
}
