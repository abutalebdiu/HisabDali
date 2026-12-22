<?php

namespace App\Modules\DailyDeposits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Support\FieldRules;

/** M38 The owner's rules about the daily deposit. Added by hand (batch 21). */
class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['back_days'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['sms' => $this->boolean('sms')]);
    }

    public function rules(): array
    {
        return ['back_days' => ['required', ...FieldRules::count(0, (int) DailySettings::get('back_days_max'))], 'sms' => ['boolean'], 'paper' => ['required', ...FieldRules::oneOf(DailySettings::PAPERS)]];
    }

    /** @return array{back_days: int, sms: int, paper: string} */
    public function values(): array
    {
        return ['back_days' => (int) $this->validated('back_days'), 'sms' => (int) $this->validated('sms'), 'paper' => (string) $this->validated('paper')];
    }

    public function attributes(): array
    {
        return (array) __('daily_deposits.settings.fields');
    }
}
