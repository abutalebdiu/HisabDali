<?php

namespace App\Modules\StaffMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\StaffMoney\Support\StaffMoneySettings;
use App\Support\FieldRules;

/** M79.06 The owner's rules about advances. Added by hand (batch 19). */
class StaffMoneySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['limit_percent'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['self_ask' => $this->boolean('self_ask')]);
    }

    public function rules(): array
    {
        return ['self_ask' => ['boolean'], 'limit_percent' => ['required', ...FieldRules::count(...StaffMoneySettings::RANGES['limit_percent'])], 'over' => ['required', ...FieldRules::oneOf(['warn', 'refuse'])]];
    }

    /** @return array{self_ask: int, limit_percent: int, over: string} */
    public function values(): array
    {
        return ['self_ask' => (int) $this->validated('self_ask'), 'limit_percent' => (int) $this->validated('limit_percent'), 'over' => (string) $this->validated('over')];
    }

    public function attributes(): array
    {
        return (array) __('staff_advances.settings.fields');
    }
}
