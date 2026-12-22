<?php

namespace App\Modules\Agents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Agents\Models\AgentSettlement;
use App\Modules\Agents\Support\AgentSettings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/**
 * M19.07 Money that changes hands: for which jobs, how and when. The seller
 * also says into or out of which account, and what really came. Added by hand
 * (batch 17).
 */
class AgentHandOverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['came'];
    }

    protected function textFields(): array
    {
        return ['reference', 'reason'];
    }

    public function rules(): array
    {
        $max = (int) AgentSettings::get('max_lines');
        $lists = ['jobs' => ['nullable', 'array', 'max:'.$max], 'jobs.*' => ['uuid'], 'fees' => ['nullable', 'array', 'max:'.$max], 'fees.*' => ['uuid']];
        $how = [
            'way' => ['required', ...FieldRules::oneOf(AgentSettlement::WAYS)],
            'reference' => ['nullable', 'required_unless:way,cash', ...FieldRules::shortText(60)],
            'paid_on' => ['required', ...FieldRules::businessDate()],
        ];

        if ($this->routeIs('agent.*')) {
            return $lists + $how;
        }

        $accounts = ['account_id' => ['required', ...FieldRules::oneOf(array_map(strval(...), array_keys(MoneyAccounts::options())))]];
        $category = FieldRules::oneOf(array_map(strval(...), array_keys(CategoryVouchers::categoryOptions('expense'))));

        if ($this->routeIs('panel.agent_money.fees.store')) {
            return $lists + $how + $accounts + ['fee_category_id' => ['required', ...$category]];
        }

        $came = ['came' => ['required', ...FieldRules::moneyOrZero()], 'fee_category_id' => ['nullable', ...$category], 'reason' => ['nullable', ...FieldRules::shortText(200)]];

        return $accounts + $came + ($this->routeIs('panel.agent_money.confirm') ? [] : $lists + $how);
    }

    /** @return array{way: string, reference: ?string, paid_on: string} */
    public function how(): array
    {
        return ['way' => (string) $this->validated('way'), 'reference' => $this->validated('reference') ?: null, 'paid_on' => (string) $this->validated('paid_on')];
    }

    /** @return list<string> */
    public function picked(string $key): array
    {
        return array_values(array_unique((array) ($this->validated($key) ?? [])));
    }

    public function came(): int
    {
        return Money::toPaisa((string) $this->validated('came'));
    }

    public function messages(): array
    {
        return ['reference.required_unless' => __('agent_money.reference_needed')];
    }

    public function attributes(): array
    {
        return (array) __('agent_money.fields');
    }
}
