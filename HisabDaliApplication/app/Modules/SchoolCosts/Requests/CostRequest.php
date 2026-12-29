<?php

namespace App\Modules\SchoolCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\SchoolCosts\Support\Costs;
use App\Support\FieldRules;

/** M73.05 The short form of a cost of a school or madrasa. Added by hand (batch 43). */
class CostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['amount', 'day'];
    }

    protected function textFields(): array
    {
        return ['who', 'words'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(array_keys(Costs::KINDS))],
            'amount' => ['required', ...FieldRules::money(), 'gt:0'],
            'day' => ['required', ...FieldRules::businessDate()],
            'pay' => ['required', ...FieldRules::oneOf(['now', 'owed'])],
            'account_id' => ['nullable', 'required_if:pay,now', 'uuid'],
            'fund_id' => ['nullable', 'uuid'],
            'heading_id' => ['nullable', 'required_if:kind,other', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'who' => ['nullable', ...FieldRules::shortText(100)],
            'words' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function messages(): array
    {
        return ['account_id.required_if' => __('school_costs.errors.account'), 'heading_id.required_if' => __('school_costs.errors.heading')];
    }

    public function attributes(): array
    {
        return (array) __('school_costs.fields');
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return ['paisa' => Money::toPaisa((string) $this->validated('amount'))] + $this->safe()->except(['amount']);
    }
}
