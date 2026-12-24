<?php

namespace App\Modules\CoopLoans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M49.03 The society's own limits for loans; empty = not checked. Added by hand (batch 30). */
class LoanRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['loan_times', 'loan_most', 'loan_guarantors'];
    }

    public function rules(): array
    {
        return [
            'loan_times' => ['nullable', ...FieldRules::count(1, 100)],
            'loan_most' => ['nullable', ...FieldRules::money(), 'max:999999999.99'],
            'loan_one' => ['nullable', 'boolean'],
            'loan_guarantors' => ['nullable', ...FieldRules::count(1, 10)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('coop_loans.fields');
    }

    /** Keys of CoopSettings. @return array<string, mixed> */
    public function values(): array
    {
        $number = fn (string $k) => $this->validated($k) === null ? null : (int) $this->validated($k);

        return ['loan_times' => $number('loan_times'), 'loan_most_paisa' => $this->validated('loan_most') === null ? null : Num::parse((string) $this->validated('loan_most'), 2), 'loan_one' => $this->boolean('loan_one'), 'loan_guarantors' => $number('loan_guarantors')];
    }
}
