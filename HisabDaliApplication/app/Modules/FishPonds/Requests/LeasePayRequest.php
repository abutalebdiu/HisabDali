<?php

namespace App\Modules\FishPonds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M85.01 Money of a lease: for which day of it, how much, paid now or owed. Added by hand (batch 47). */
class LeasePayRequest extends FormRequest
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
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('day')) && $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day')))]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'due' => ['nullable', ...FieldRules::planDate()],
            'amount' => ['required', ...FieldRules::money()],
            'pay' => ['required', ...FieldRules::oneOf(['now', 'due'])],
            'payment_account_id' => $this->input('pay') === 'due' ? ['exclude'] : ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array<string, mixed> as Leases::pay() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return array_diff_key($v, ['amount' => 1]) + ['amount_paisa' => Money::toPaisa((string) $v['amount'])];
    }

    public function attributes(): array
    {
        return (array) __('fish_leases.fields');
    }
}
