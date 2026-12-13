<?php

namespace App\Modules\Loans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Loans\Support\LoanSettings;
use App\Support\FieldRules;

/** Reason to reverse one entry of a loan (FR-M13.05-15, 10–250 characters). Added by hand. */
class LoanReverseRequest extends FormRequest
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
        [$min, $max] = LoanSettings::range('reason');

        return [
            'voucher_id' => ['required', 'uuid'],
            'reason' => ['required', ...FieldRules::shortText($max), "min:{$min}"],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => __('loans.fields.reason'), 'voucher_id' => __('loans.fields.voucher')];
    }
}
