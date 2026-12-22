<?php

namespace App\Modules\DailyDeposits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\ScheduleRules;
use App\Support\FieldRules;

/** M38.01 One target in full: new, or changed from a day on. Added by hand (batch 21). */
class TargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['from', 'amount'];
    }

    public function rules(): array
    {
        return [
            'duty' => ['sometimes', 'required', 'uuid'],
            'mode' => ['required', ...FieldRules::oneOf([DailyDay::FIXED, DailyDay::VARIABLE])],
            'amount' => ['nullable', 'required_if:mode,'.DailyDay::FIXED, ...FieldRules::money()],
            'weekdays' => ['required', 'array'],
            'weekdays.*' => FieldRules::oneOf(ScheduleRules::WEEKDAYS),
            'from' => ['required', ...FieldRules::planDate()],
        ];
    }

    /** @return array{mode: string, amount: ?int, weekdays: list<string>} */
    public function values(): array
    {
        $amount = $this->validated('amount');

        return ['mode' => (string) $this->validated('mode'), 'amount' => blank($amount) ? null : Money::toPaisa((string) $amount), 'weekdays' => array_values((array) $this->validated('weekdays'))];
    }

    public function messages(): array
    {
        return ['amount.required_if' => __('daily_deposits.errors.amount'), 'weekdays.required' => __('daily_deposits.errors.weekdays')];
    }

    public function attributes(): array
    {
        return (array) __('daily_targets.fields');
    }
}
