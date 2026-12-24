<?php

namespace App\Modules\MosqueCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueCosts\Support\Costs;
use App\Support\FieldRules;

/** M48.04 The short form of a cost of the mosque. Added by hand (batch 30). */
class CostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'people'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(array_keys(Costs::KINDS))],
            'amount' => ['required', ...FieldRules::money()],
            'day' => ['required', ...FieldRules::businessDate()],
            'account_id' => ['required', 'uuid'],
            'fund_id' => ['nullable', 'uuid'],
            'heading_id' => ['nullable', 'required_if:kind,other', 'uuid'],
            'words' => ['nullable', 'required_if:kind,help', ...FieldRules::shortText(300)],
            'people' => ['nullable', ...FieldRules::count(1, 100000)],
            'party_id' => ['nullable', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('mosque_costs.fields');
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();

        return array_diff_key($v, ['amount' => 1]) + ['paisa' => Money::toPaisa((string) $v['amount']), 'fund_id' => null];
    }
}
