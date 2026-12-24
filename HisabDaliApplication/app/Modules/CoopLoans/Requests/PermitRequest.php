<?php

namespace App\Modules\CoopLoans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CoopLoans\Models\CoopLoanPermit;
use App\Support\FieldRules;

/** M49.03 The paper an admin writes down before loans are opened; what may not be missing is asked again by LoanPermits. Added by hand (batch 30). */
class PermitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['given_by', 'number', 'checked_by', 'words'];
    }

    public function rules(): array
    {
        $platform = $this->route('business') === null;

        return [
            'kind' => $platform ? ['prohibited'] : ['required', ...FieldRules::oneOf(CoopLoanPermit::KINDS)],
            'given_by' => ['required', ...FieldRules::shortText(150), 'min:3'],
            'number' => ['required', ...FieldRules::shortText(80)],
            'issued_on' => ['required', ...FieldRules::businessDate()],
            'valid_until' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:issued_on'],
            'no_end' => ['nullable', 'boolean'],
            'checked_by' => ['required', ...FieldRules::shortText(120), 'min:3'],
            'words' => ['required', ...FieldRules::longText(2000), 'min:10'],
        ];
    }

    public function attributes(): array
    {
        return collect((array) __('coop_loan_permits.fields'))->all();
    }
}
