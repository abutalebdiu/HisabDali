<?php

namespace App\Modules\ServiceOffices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Support\Bills;
use App\Support\FieldRules;

/** M81.16 Money an office gave for several bills, written down by the provider. Added by hand (batch 48). */
class OfficeTakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do it is asked by the route or the page, and again under the lock.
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

    public function paisa(): int
    {
        return Money::toPaisa((string) $this->validated('amount'));
    }

    public function attributes(): array
    {
        return (array) __('service_offices.fields');
    }
}
