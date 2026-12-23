<?php

namespace App\Modules\FuelLogs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FuelLogs\Support\FuelSettings;

/** M40.02 How much the tanks of a vehicle hold and how far it should go. Added by hand (batch 25). */
class TankRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['tanks.*.size', 'tanks.*.expected'];
    }

    public function rules(): array
    {
        return ['tanks' => ['required', 'array:'.implode(',', array_keys(FuelSettings::UNITS))], 'tanks.*' => ['array:size,expected'],
            'tanks.*.size' => ['nullable', 'numeric', 'decimal:0,1', 'gt:0', 'max:5000'], 'tanks.*.expected' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:500']];
    }

    /** @return array<string, array{size: ?string, expected: ?string}> */
    public function rows(): array
    {
        return array_map(fn (array $r) => ['size' => $r['size'] ?? null, 'expected' => $r['expected'] ?? null], (array) $this->validated('tanks'));
    }

    public function attributes(): array
    {
        return ['tanks.*.size' => __('fuel_logs.tank.size'), 'tanks.*.expected' => __('fuel_logs.tank.expected')];
    }
}
