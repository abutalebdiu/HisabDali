<?php

namespace App\Modules\TailorMeasures\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\TailorMeasures\Support\TailorSettings;
use App\Support\FieldRules;

/** M62.02 What a tailor's shop sets for itself. Added by hand (batch 37). */
class TailorSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['measure_months', 'day_orders', 'fitting_days'];
    }

    public function rules(): array
    {
        return [
            'measure_months' => ['required', ...FieldRules::count(...TailorSettings::get('measure_months_range'))],
            'day_orders' => ['nullable', ...FieldRules::count(0, 500)],
            'fitting_days' => ['nullable', ...FieldRules::count(...TailorSettings::get('fitting_days_range'))],
            'closed_days' => ['nullable', 'array', 'max:6'],
            'closed_days.*' => ['integer', 'between:0,6'],
            'terms' => ['nullable', 'string', 'max:'.TailorSettings::get('terms_max')],
        ];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $days = array_values(array_unique(array_map(intval(...), (array) ($v['closed_days'] ?? []))));
        sort($days);

        return ['measure_months' => (int) $v['measure_months'], 'day_orders' => (int) ($v['day_orders'] ?? 0), 'fitting_days' => (int) ($v['fitting_days'] ?? 0), 'closed_days' => $days, 'terms' => trim((string) ($v['terms'] ?? ''))];
    }

    public function attributes(): array
    {
        return (array) __('tailor_measures.settings.fields');
    }
}
