<?php

namespace App\Modules\Payroll\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Payroll\Support\PayrollSettings;

/** M79 Why pay is taken back; undoing a run in the books wants more letters. Added by hand (batch 19). */
class PayReasonRequest extends FormRequest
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
        [$min, $max] = (array) PayrollSettings::get($this->routeIs('panel.payroll.reverse') ? 'reverse_reason' : 'reason');

        return ['reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function attributes(): array
    {
        return ['reason' => __('payroll.fields.reason')];
    }
}
