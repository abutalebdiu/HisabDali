<?php

namespace App\Modules\SalonCommission\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Budgets\Support\Months;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M42.04 More or less by hand for somebody's month, with why. Added by hand (batch 26). */
class CommissionChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'month' => ['required', 'date_format:Y-m', 'after_or_equal:'.Months::add(Months::now(), -24), 'before_or_equal:'.Months::now()],
            'side' => ['required', ...FieldRules::oneOf(['plus', 'minus'])],
            'amount' => ['required', ...FieldRules::money(), 'max:10000000'],
            'reason' => ['required', 'min:3', ...FieldRules::shortText(200)],
        ];
    }

    /** Below zero when it is taken off. */
    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('amount')) * ($this->validated('side') === 'minus' ? -1 : 1);
    }

    public function attributes(): array
    {
        return (array) __('salon_commission.fields');
    }
}
