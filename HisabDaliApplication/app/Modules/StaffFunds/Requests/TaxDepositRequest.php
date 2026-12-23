<?php

namespace App\Modules\StaffFunds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M79.10 Tax kept from salaries is deposited: which month, how much, from where, the challan. Added by hand (batch 26). */
class TaxDepositRequest extends FormRequest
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
        return ['challan_no', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(collect($this->only(['day', 'challan_on', 'month', 'challan_no']))->map(fn ($v) => is_string($v) ? trim((string) BanglaInput::digits($v)) : $v)->all());
    }

    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m'], 'amount' => ['required', ...FieldRules::money()], 'account_id' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()],
            'challan_no' => ['required', ...FieldRules::shortText(60)], 'challan_on' => ['required', ...FieldRules::businessDate()], 'note' => ['nullable', ...FieldRules::shortText(200)], 'key' => ['required', 'uuid'],
        ];
    }

    /** @return array{month: string, amount: int, account_id: string, day: string, challan_no: string, challan_on: string, note: ?string, key: string} */
    public function details(): array
    {
        return ['amount' => Money::toPaisa((string) $this->validated('amount')), 'note' => $this->validated('note') ?: null] + array_map(strval(...), $this->safe()->only(['month', 'account_id', 'day', 'challan_no', 'challan_on', 'key']));
    }

    public function attributes(): array
    {
        return (array) __('salary_tax.deposit_fields');
    }
}
