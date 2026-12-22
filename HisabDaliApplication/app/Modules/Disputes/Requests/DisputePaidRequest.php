<?php

namespace App\Modules\Disputes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Support\FieldRules;

/** M20.02 The seller gave the money back: out of which account, under which heading, how, when and with which number. Added by hand (batch 16). */
class DisputePaidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['paid_ref'];
    }

    public function rules(): array
    {
        return [
            'account_id' => ['required', ...FieldRules::oneOf(array_map(strval(...), array_keys(MoneyAccounts::options())))],
            'category_id' => ['required', ...FieldRules::oneOf(array_map(strval(...), array_keys(CategoryVouchers::categoryOptions('expense'))))],
            'paid_on' => ['required', ...FieldRules::businessDate()],
            'paid_how' => ['required', ...FieldRules::oneOf(Dispute::HOW)],
            'paid_ref' => ['nullable', 'required_unless:paid_how,cash', ...FieldRules::shortText(60)],
        ];
    }

    public function messages(): array
    {
        return ['paid_ref.required_unless' => __('dispute.errors.need_ref')];
    }

    public function attributes(): array
    {
        return (array) __('dispute.fields');
    }
}
