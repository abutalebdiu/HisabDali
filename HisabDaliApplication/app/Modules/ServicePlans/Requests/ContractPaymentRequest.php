<?php

namespace App\Modules\ServicePlans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBooks\Support\BooksSettings;
use App\Support\FieldRules;

/** M81.16 Money for a contract that was taken by hand. What is owed is looked at by ContractMoney, under the lock. Added by hand (batch 48). */
class ContractPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'taken_on'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', ...FieldRules::money()],
            'method' => ['required', ...FieldRules::oneOf(BooksSettings::METHODS)],
            'taken_on' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_contracts.fields');
    }

    /** @return array<string, mixed> for ContractMoney::take */
    public function details(): array
    {
        return ['amount_paisa' => Money::toPaisa((string) $this->validated('amount'))] + $this->safe()->only(['method', 'taken_on', 'note', 'form_key']);
    }
}
