<?php

namespace App\Modules\CoopLoans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Loans\Requests\LoanRequest;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;

/** M49.03 Money on a member's loan: paying out, an instalment, everything at once, many at once, letting off, undoing. Which boxes are needed goes by the route. Added by hand (batch 30). */
class LoanMoneyFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['sum', 'let_charge', 'charge', 'loan', 'sums.*'];
    }

    protected function textFields(): array
    {
        return ['reason', 'note'];
    }

    public function rules(): array
    {
        $step = str((string) $this->route()?->getName())->afterLast('coop_loans.')->toString();
        $day = ['day' => ['required', ...FieldRules::businessDate()]];
        $key = ['form_key' => ['required', 'uuid']];
        $account = ['account_id' => ['required', 'uuid', LoanRequest::paymentAccountRule(CurrentBusiness::id())]];
        $note = ['note' => ['nullable', ...FieldRules::shortText(200)]];
        $money = [...FieldRules::moneyOrZero(), 'max:999999999.99'];

        return match ($step) {
            'pay' => $day + $key + $account + $note + ['first_due_on' => ['required', ...FieldRules::planDate(), 'after_or_equal:day'], 'told' => ['accepted']],
            'take' => $day + $key + $account + $note + ['sum' => ['required', ...FieldRules::money(), 'max:999999999.99']],
            'close' => $day + $key + $account + $note + ['let_charge' => ['nullable', ...$money], 'reason' => ['nullable', ...FieldRules::shortText(200)]],
            'sheet.save' => $day + $key + $account + ['sums' => ['required', 'array', 'max:500'], 'sums.*' => ['nullable', ...$money]],
            'let' => $day + $key + ['charge' => ['nullable', ...$money], 'loan' => ['nullable', ...$money], 'reason' => ['required', ...FieldRules::shortText(200), 'min:3']],
            default => ['what' => ['required', 'string', 'regex:/^[vl]:[0-9a-f-]{36}$/'], 'reason' => ['required', 'string', 'min:10', 'max:250']],
        };
    }

    public function messages(): array
    {
        return ['told.accepted' => __('coop_loans.errors.told')];
    }

    public function attributes(): array
    {
        return ['sums.*' => __('coop_loans.fields.sum'), 'what' => __('coop_loans.undo.which')] + (array) __('coop_loans.fields');
    }

    /** A sum in paisa, 0 when the box is empty. */
    public function paisa(string $box): int
    {
        return Num::parse((string) ($this->validated($box) ?: '0'), 2);
    }

    /** @return array<string, int> loan id => paisa, only what is written */
    public function sums(): array
    {
        return array_filter(array_map(fn ($v) => Num::parse((string) ($v ?: '0'), 2), (array) $this->validated('sums')));
    }
}
