<?php

namespace App\Modules\ServiceBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M81.09, M81.08 All or a part of what is left is let off, with a reason the buyer does not read. Added by hand (batch 23). */
class LetOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['off_amount'];
    }

    protected function textFields(): array
    {
        return ['off_why'];
    }

    public function rules(): array
    {
        return [
            'off_amount' => ['required', ...FieldRules::money()],
            'off_why' => ['required', 'min:3', ...FieldRules::shortText(250)],
            // What the page said is left: pressed twice, it lets off once.
            'off_left' => ['required', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_bill.fields');
    }

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('off_amount'));
    }
}
