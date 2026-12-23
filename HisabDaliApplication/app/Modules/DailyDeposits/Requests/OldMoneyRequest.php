<?php

namespace App\Modules\DailyDeposits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M38.02 Old money of a driver, on his own page. Added by hand (batch 21). */
class OldMoneyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['day', 'amount'];
    }

    protected function textFields(): array
    {
        return ['late_reason'];
    }

    public function rules(): array
    {
        return ['day' => ['required', ...FieldRules::businessDate()], 'amount' => ['required', ...FieldRules::money()], 'account_id' => ['required', 'uuid'], 'key' => ['required', 'uuid'], 'late_reason' => ['nullable', ...FieldRules::shortText((int) DailySettings::get('note'))]];
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('amount'));
    }

    public function attributes(): array
    {
        return (array) __('daily_deposits.fields');
    }
}
