<?php

namespace App\Modules\Repairs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Repairs\Support\RepairSettings;
use App\Support\FieldRules;

/** M63.03 What the repair table sets for itself. Added by hand (batch 38). */
class RepairSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['warranty_days', 'collect_days'];
    }

    public function rules(): array
    {
        return ['ask_yes' => ['nullable', 'boolean'], 'warranty_days' => ['nullable', ...FieldRules::count(0, (int) RepairSettings::get('warranty_days_max'))], 'collect_days' => ['nullable', ...FieldRules::count(0, (int) RepairSettings::get('collect_days_max'))], 'terms' => ['nullable', 'string', 'max:'.RepairSettings::get('terms_max')]];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return ['ask_yes' => empty($v['ask_yes']) ? 0 : 1, 'warranty_days' => (int) ($v['warranty_days'] ?? 0), 'collect_days' => (int) ($v['collect_days'] ?? 0), 'terms' => trim((string) ($v['terms'] ?? ''))];
    }

    public function attributes(): array
    {
        return (array) __('repairs.settings.fields');
    }
}
