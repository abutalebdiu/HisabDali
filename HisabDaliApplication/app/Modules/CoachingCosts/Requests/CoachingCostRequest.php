<?php

namespace App\Modules\CoachingCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CoachingCosts\Support\Costs;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M74.05 The short form of a cost of a coaching centre. Added by hand (batch 44). */
class CoachingCostRequest extends FormRequest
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
            'batch' => ['nullable', 'uuid'],
            'heading_id' => ['nullable', 'required_if:kind,other', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'who' => ['nullable', ...FieldRules::shortText(100)],
            'words' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function messages(): array
    {
        return ['account_id.required_if' => __('coaching_costs.errors.account'), 'heading_id.required_if' => __('coaching_costs.errors.heading')];
    }

    public function attributes(): array
    {
        return (array) __('coaching_costs.fields');
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return ['paisa' => Money::toPaisa((string) $this->validated('amount'))] + $this->safe()->except(['amount']);
    }
}
