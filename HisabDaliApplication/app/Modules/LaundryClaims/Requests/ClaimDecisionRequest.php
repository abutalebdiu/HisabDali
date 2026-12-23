<?php

namespace App\Modules\LaundryClaims\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\SalonPackages\Requests\Concerns\PaysNow;
use App\Support\FieldRules;

/** M43.05 What was agreed for a claim, and a payment for it. Added by hand (batch 27). */
class ClaimDecisionRequest extends FormRequest
{
    use PaysNow;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['agreed', 'on_account', 'payments.*.amount'];
    }

    public function rules(): array
    {
        if ($this->routeIs('panel.laundry_claims.agree')) {
            return ['agreed' => ['required', ...FieldRules::moneyOrZero()], 'let_off' => ['nullable', 'boolean']];
        }

        return ['form_key' => ['required', 'uuid'], 'on_account' => ['nullable', ...FieldRules::moneyOrZero()]] + $this->payRules();
    }

    public function attributes(): array
    {
        return (array) __('laundry_claims.fields') + ['payments.*.account_id' => __('laundry_claims.pay.from'), 'payments.*.amount' => __('laundry_claims.pay.sum')];
    }

    public function agreed(): int
    {
        return Money::toPaisa(SaleBuilder::taka($this->validated('agreed')));
    }

    /** @return array<string, mixed> for Claims::pay */
    public function payment(): array
    {
        $on = $this->validated('on_account');
        $pay = $this->pay();
        $credit = filled($on) ? Money::toPaisa(SaleBuilder::taka($on)) : 0;

        // With a sum on the account, an empty sum of money means none, not "the rest".
        return ['form_key' => $this->validated('form_key'), 'on_account' => $credit, 'payments' => $pay['auto_pay'] && $credit > 0 ? [] : $pay['payments'], 'auto_pay' => $pay['auto_pay'] && $credit === 0];
    }
}
