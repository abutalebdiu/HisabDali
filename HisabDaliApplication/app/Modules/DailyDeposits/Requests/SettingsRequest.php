<?php

namespace App\Modules\DailyDeposits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\Ledger\Support\Money;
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
        return ['back_days', 'notice_hour', 'late_until', 'waiver_max', 'waiver_month_max'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['sms' => $this->boolean('sms'), 'notice' => $this->boolean('notice'), 'late_ask' => $this->boolean('late_ask')]);
    }

    public function rules(): array
    {
        return ['back_days' => ['required', ...FieldRules::count(0, (int) DailySettings::get('back_days_max'))], 'sms' => ['boolean'], 'paper' => ['required', ...FieldRules::oneOf(DailySettings::PAPERS)],
            // Batch 22.
            'notice' => ['boolean'], 'notice_hour' => ['nullable', ...FieldRules::count(12, 23)], 'late_ask' => ['boolean'], 'late_until' => ['nullable', ...FieldRules::count(0, 12)],
            'waiver_max' => ['nullable', ...FieldRules::moneyOrZero()], 'waiver_month_max' => ['nullable', ...FieldRules::moneyOrZero()]];
    }

    /** The part of batch 22 only when its boxes were on the page. @return array<string, int|string|null> */
    public function values(): array
    {
        return ['back_days' => (int) $this->validated('back_days'), 'sms' => (int) $this->validated('sms'), 'paper' => (string) $this->validated('paper')] + ($this->has('notice_hour') ? [
            'notice' => (int) $this->validated('notice'), 'notice_hour' => (int) ($this->validated('notice_hour') ?? DailySettings::EDITABLE['notice_hour']), 'late_ask' => (int) $this->validated('late_ask'), 'late_until' => (int) ($this->validated('late_until') ?? 0),
            'waiver_max' => $this->paisa('waiver_max'), 'waiver_month_max' => $this->paisa('waiver_month_max')] : []);
    }

    private function paisa(string $field): ?int
    {
        return blank($this->validated($field)) ? null : Money::toPaisa((string) $this->validated($field));
    }

    public function attributes(): array
    {
        return (array) __('daily_deposits.settings.fields');
    }
}
