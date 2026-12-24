<?php

namespace App\Modules\FlatCosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FlatCosts\Support\BuildingCosts;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M50.03 The short form of a cost of the building. Added by hand (batch 31). */
class FlatCostRequest extends FormRequest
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
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(array_keys(BuildingCosts::KINDS))],
            'amount' => ['required', ...FieldRules::money()],
            'day' => ['required', ...FieldRules::businessDate()],
            'account_id' => ['required', 'uuid'],
            'fund_id' => ['nullable', 'uuid'],
            'heading_id' => ['nullable', 'required_if:kind,other', 'uuid'],
            'words' => ['nullable', ...FieldRules::shortText(300)],
            'party_id' => ['nullable', 'uuid'],
            'work_id' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('flat_costs.fields');
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();

        return array_diff_key($v, ['amount' => 1]) + ['paisa' => Money::toPaisa((string) $v['amount']), 'fund_id' => null];
    }
}
