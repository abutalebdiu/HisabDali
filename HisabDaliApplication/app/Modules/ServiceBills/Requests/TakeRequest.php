<?php

namespace App\Modules\ServiceBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Support\Bills;
use App\Support\FieldRules;

/** M81.09 Money taken for a bill, written down at the door: how much, how, and the number of the bKash or Nagad payment when there is one. How much is left is looked at by Bills, under the lock. Added by hand (batch 23). */
class TakeRequest extends FormRequest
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
        return ['reference'];
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', ...FieldRules::money()],
            'method' => ['required', ...FieldRules::oneOf(Bills::METHODS)],
            'reference' => ['nullable', ...FieldRules::shortText(60)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_bill.fields');
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('amount'));
    }
}
