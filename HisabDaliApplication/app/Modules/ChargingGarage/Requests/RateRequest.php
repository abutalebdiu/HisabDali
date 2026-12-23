<?php

namespace App\Modules\ChargingGarage\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M40.04 A price from a day on; an empty price ends it. Added by hand (batch 26). */
class RateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['price', 'from_on'];
    }

    public function rules(): array
    {
        return [
            'what' => ['required', ...FieldRules::oneOf(ChargingRate::WHAT)], 'kind' => ['nullable', ...FieldRules::oneOf(ChargingVehicle::KINDS)], 'charging_vehicle_id' => ['nullable', 'uuid'],
            'price' => ['nullable', ...($this->boolean('stop') ? [] : ['required']), ...FieldRules::money()], 'from_on' => ['required', ...FieldRules::planDate(), 'before_or_equal:'.now('Asia/Dhaka')->addYear()->toDateString()], 'stop' => ['nullable', 'boolean'],
        ];
    }

    public function paisa(): ?int
    {
        return $this->boolean('stop') ? null : Money::toPaisa((string) $this->validated('price'));
    }

    public function attributes(): array
    {
        return (array) __('charging.fields');
    }
}
