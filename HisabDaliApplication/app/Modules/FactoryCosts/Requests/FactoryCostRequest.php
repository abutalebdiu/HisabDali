<?php

namespace App\Modules\FactoryCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FactoryCosts\Support\Costs;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M70.04 A cost of production. Whether heading, account and order are of this business is asked by Support\Costs. Added by hand (batch 42). */
class FactoryCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['sum'];
    }

    protected function textFields(): array
    {
        return ['who', 'words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day'))) ?: null]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(array_keys(Costs::KINDS))],
            'heading_id' => ['nullable', 'required_if:kind,other', 'uuid'],
            'order' => ['nullable', 'uuid'],
            'sum' => ['required', ...FieldRules::money(), 'gt:0'],
            'day' => ['required', ...FieldRules::businessDate()],
            'pay' => ['required', ...FieldRules::oneOf(['now', 'owed'])],
            'account_id' => ['nullable', 'required_if:pay,now', 'uuid'],
            'who' => ['nullable', 'required_if:pay,owed', ...FieldRules::shortText(80)],
            'words' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function messages(): array
    {
        return ['who.required_if' => __('factory_costs.errors.who'), 'account_id.required_if' => __('factory_costs.errors.account'), 'heading_id.required_if' => __('factory_costs.errors.heading')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('factory_costs.fields'));
    }

    /** @return array<string, mixed> for Support\Costs::write(), the sum in paisa */
    public function values(): array
    {
        return ['paisa' => Money::toPaisa((string) $this->validated('sum'))] + $this->safe()->except(['sum']);
    }
}
