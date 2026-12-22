<?php

namespace App\Modules\Hr\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hr\Support\HrSettings;
use App\Support\FieldRules;

/** M79.02 What the owner sets for the attendance of the business. Added by hand (batch 18). */
class HrSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['edit_days', 'half_late_minutes', 'half_work_percent', 'over_after'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['self_check' => $this->boolean('self_check'), 'self_code' => $this->boolean('self_code'), 'weekly_off' => $this->input('weekly_off') ?? []]);
    }

    public function rules(): array
    {
        return [
            'weekly_off' => ['array', 'max:6'],
            'weekly_off.*' => FieldRules::oneOf(HrSettings::WEEK),
            'self_check' => ['boolean'],
            'self_code' => ['boolean'],
        ] + collect(['edit_days', 'half_late_minutes', 'half_work_percent', 'over_after'])->mapWithKeys(fn ($k) => [$k => ['required', ...FieldRules::count(...HrSettings::RANGES[$k])]])->all();
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->validated();

        return ['weekly_off' => array_values(array_intersect(HrSettings::WEEK, (array) ($data['weekly_off'] ?? []))), 'self_check' => (int) $data['self_check'], 'self_code' => (int) $data['self_code']]
            + array_map(intval(...), array_intersect_key($data, array_flip(['edit_days', 'half_late_minutes', 'half_work_percent', 'over_after'])));
    }

    public function attributes(): array
    {
        return (array) __('hr_attendance.settings.fields');
    }
}
