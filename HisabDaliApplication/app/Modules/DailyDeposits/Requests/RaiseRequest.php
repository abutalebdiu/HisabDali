<?php

namespace App\Modules\DailyDeposits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M38.01 "All CNGs 100 taka more from Friday". Added by hand (batch 21). */
class RaiseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['from', 'by'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['all' => $this->boolean('all')]);
    }

    public function rules(): array
    {
        return [
            'all' => ['boolean'],
            'kind' => ['nullable', 'string', 'max:30'],
            'targets' => ['array', 'max:500'],
            'targets.*' => ['uuid'],
            'how' => ['required', ...FieldRules::oneOf(['more', 'less', 'to'])],
            'by' => ['required', ...FieldRules::money()],
            'from' => ['required', ...FieldRules::planDate()],
        ];
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('by'));
    }

    public function attributes(): array
    {
        return ['by' => __('daily_targets.fields.amount')] + (array) __('daily_targets.fields');
    }
}
