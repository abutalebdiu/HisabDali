<?php

namespace App\Modules\Payroll\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Payroll\Models\PayChange;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Support\FieldRules;

/** M79.05 More or less money by hand, or a fine, always with why. Added by hand (batch 19). */
class PayChangeRequest extends FormRequest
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
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) PayrollSettings::get('reason');

        return [
            'kind' => ['required', ...FieldRules::oneOf(PayChange::KINDS)],
            'amount' => ['required', ...FieldRules::money(), 'max:'.(int) PayrollSettings::get('max_taka')],
            'reason' => ['required', 'string', 'min:'.$min, 'max:'.$max],
        ];
    }

    public function attributes(): array
    {
        return ['kind' => __('payroll.fields.change_kind'), 'amount' => __('payroll.fields.amount'), 'reason' => __('payroll.fields.reason')];
    }
}
