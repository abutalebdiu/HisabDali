<?php

namespace App\Modules\ConProjects\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Support\FieldRules;

/** M45 The contractor's own settings of the projects; the other parts have forms of their own on the same page. Added by hand (batch 28). */
class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['progress_warn'];
    }

    public function rules(): array
    {
        return ['own_sites' => ['nullable', 'boolean'], 'materials_used_at_once' => ['nullable', 'boolean'], 'progress_warn' => ['required', ...FieldRules::count(...(array) ProjectSettings::get('ranges.progress_warn'))]];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return ['own_sites' => $this->boolean('own_sites'), 'progress_warn' => (int) $this->validated('progress_warn')] + ($this->has('materials_used_at_once') ? ['materials_used_at_once' => $this->boolean('materials_used_at_once')] : []);
    }

    public function attributes(): array
    {
        return ['progress_warn' => __('con_projects.settings.progress_warn')];
    }
}
