<?php

namespace App\Modules\Trips\Requests;

use App\Modules\Trips\Support\TripSettings;
use App\Support\FieldRules;

/** M39.04 It went, or it is over: the day, the km, and at the end fuel and the weights at unloading. Added by hand (batch 24). */
class StepRequest extends TripForm
{
    protected function numericFields(): array
    {
        return ['odometer_out', 'odometer_in', 'fuel_litres', 'weights.*'];
    }

    public function rules(): array
    {
        $km = ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:9999999'];

        return ['day' => ['required', ...FieldRules::businessDate()], 'odometer_out' => $km, 'odometer_in' => $km, 'fuel_litres' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999'],
            'weights' => ['nullable', 'array'], 'weights.*' => ['nullable', ...FieldRules::quantity(), 'max:'.(int) TripSettings::get('weight_max')]];
    }

    /** @return array{odometer_in: ?float, fuel_litres: ?float, weights: array<string, string>} */
    public function values(): array
    {
        $v = $this->validated();
        $number = fn (string $key) => blank($v[$key] ?? null) ? null : (float) $v[$key];

        return ['odometer_in' => $number('odometer_in'), 'fuel_litres' => $number('fuel_litres'), 'weights' => array_filter((array) ($v['weights'] ?? []), fn ($w) => ! blank($w))];
    }

    public function odometer(): ?float
    {
        return blank($this->validated('odometer_out')) ? null : (float) $this->validated('odometer_out');
    }

    public function attributes(): array
    {
        return parent::attributes() + ['weights.*' => __('trips.fields.weight_unloaded')];
    }
}
