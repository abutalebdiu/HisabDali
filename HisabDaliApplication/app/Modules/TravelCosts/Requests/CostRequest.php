<?php

namespace App\Modules\TravelCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Support\FieldRules;

/** M44.05 One cost of a group. Digits in Bangla or English. Added by hand (batch 28). */
class CostRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['people', 'each', 'total', 'paid', 'day'];
    }

    protected function mobileFields(): array
    {
        return ['supplier_mobile'];
    }

    protected function textFields(): array
    {
        return ['what', 'note', 'supplier_name'];
    }

    public function rules(): array
    {
        return [
            'group_id' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(TravelCost::KINDS)],
            'what' => ['required', ...FieldRules::shortText(150)],
            'party_id' => ['nullable', 'uuid'],
            'supplier_name' => ['nullable', 'min:2', ...FieldRules::shortText(100)],
            'supplier_mobile' => ['nullable', ...FieldRules::mobile()],
            'people' => ['nullable', 'required_with:each', ...FieldRules::count(1, 5000)],
            'each' => ['nullable', 'required_with:people', ...FieldRules::money()],
            'total' => ['nullable', 'required_without:each', ...FieldRules::money()],
            'pay_all' => ['nullable', 'boolean'],
            'paid' => ['nullable', ...FieldRules::moneyOrZero()],
            'account_id' => ['nullable', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return ['total.required_without' => __('travel_costs.errors.sum')];
    }

    public function attributes(): array
    {
        return (array) __('travel_costs.fields');
    }

    /** As Costs::add() takes it. @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();
        $paisa = fn (string $k) => blank($data[$k] ?? null) ? null : Money::toPaisa((string) $data[$k]);
        $total = $paisa('total') ?? (int) $data['people'] * (int) $paisa('each');

        return ['each_paisa' => $paisa('each'), 'total_paisa' => $total, 'paid_paisa' => ($data['pay_all'] ?? false) ? $total : $paisa('paid')] + $data;
    }
}
