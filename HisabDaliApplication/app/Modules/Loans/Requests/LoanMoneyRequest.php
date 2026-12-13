<?php

namespace App\Modules\Loans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * Validation for money on a loan (PG-A71): "more" = taken again or given
 * again (LR, LG, FR-M13.05-10), "back" = an instalment paid or money
 * received back (LP, LC, FR-M13.05-06, -07). Added by hand. The balance
 * check (MSG-M13.05-05) is in Loans::record, under the row lock.
 */
class LoanMoneyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['principal', 'interest', 'cost', 'fee'];
    }

    protected function textFields(): array
    {
        return ['notes'];
    }

    public function rules(): array
    {
        return [
            'action' => ['required', ...FieldRules::oneOf(['more', 'back'])],
            'voucher_date' => ['required', ...FieldRules::businessDate()],
            'account_id' => ['required', 'uuid', LoanRequest::paymentAccountRule(CurrentBusiness::id())],
            'principal' => $this->input('action') === 'more' ? ['required', ...FieldRules::money()] : ['nullable', ...FieldRules::moneyOrZero()],
            'interest' => ['nullable', ...FieldRules::moneyOrZero()],
            'cost' => ['nullable', ...FieldRules::moneyOrZero()],
            'fee' => ['nullable', ...FieldRules::moneyOrZero()],
            'notes' => ['nullable', ...FieldRules::longText(500)],
            'occurrence_id' => ['nullable', 'uuid'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isEmpty() && $this->input('action') === 'back'
                && Num::parse((string) ($this->input('principal') ?: '0'), 2) + Num::parse((string) ($this->input('interest') ?: '0'), 2) <= 0) {
                $v->errors()->add('principal', __('loans.msg.amount_needed'));
            }
        });
    }

    public function attributes(): array
    {
        return [
            'voucher_date' => __('loans.fields.voucher_date'),
            'account_id' => __('loans.fields.account_id'),
            'principal' => __('loans.fields.principal'),
            'interest' => __('loans.fields.interest'),
            'cost' => __('loans.fields.cost'),
            'fee' => __('loans.fields.fee'),
            'notes' => __('loans.fields.notes'),
        ];
    }

    /** The data Loans::record takes, in paisa. */
    public function serviceData(): array
    {
        $v = $this->validated();
        $paisa = fn (string $k) => Num::parse((string) (($v[$k] ?? '') !== '' ? $v[$k] : '0'), 2);

        return [
            'voucher_date' => $v['voucher_date'],
            'account_id' => $v['account_id'],
            'principal_paisa' => $paisa('principal'),
            'interest_paisa' => $paisa('interest'),
            'cost_paisa' => $paisa('cost'),
            'fee_paisa' => $paisa('fee'),
            'notes' => $v['notes'] ?? null,
            'occurrence_id' => $v['occurrence_id'] ?? null,
        ];
    }
}
