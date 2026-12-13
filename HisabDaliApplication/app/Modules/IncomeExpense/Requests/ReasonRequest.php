<?php

namespace App\Modules\IncomeExpense\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Support\FieldRules;

/**
 * The reason for reversing an expense or income voucher (FR-M13.03-13: 10–250
 * characters, MSG-M13.11-04).
 */
class ReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = IncomeExpenseSettings::range('reason');

        return ['reason' => ['required', ...FieldRules::shortText($max), 'min:'.$min]];
    }

    public function attributes(): array
    {
        return ['reason' => __('income_expense.fields.reason')];
    }
}
