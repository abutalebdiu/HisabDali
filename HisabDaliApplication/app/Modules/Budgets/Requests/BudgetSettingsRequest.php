<?php

namespace App\Modules\Budgets\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Budgets\Support\BudgetSettings;
use App\Support\FieldRules;

/** M23.07 Warned or not, and at how many percent the first and the second time. Added by hand (batch 23). */
class BudgetSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['first', 'second'];
    }

    public function rules(): array
    {
        return [
            'notice' => ['nullable', 'boolean'],
            'first' => ['required', ...FieldRules::count(1, (int) BudgetSettings::get('percent_max') - 1)],
            'second' => ['required', ...FieldRules::count(2, (int) BudgetSettings::get('percent_max')), 'gt:first'],
        ];
    }

    /** @return array{notice: int, first: int, second: int} */
    public function values(): array
    {
        return ['notice' => (int) $this->boolean('notice'), 'first' => (int) $this->validated('first'), 'second' => (int) $this->validated('second')];
    }

    public function attributes(): array
    {
        return (array) __('budgets.settings.fields');
    }

    public function messages(): array
    {
        return ['second.gt' => __('budgets.errors.second')];
    }
}
