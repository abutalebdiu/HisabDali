<?php

namespace App\Modules\Payroll\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;

/** M79.04 The same pay for the people ticked, from a day on. Added by hand (batch 19). */
class PayCopyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'starts_on' => ['required', ...FieldRules::planDate(), 'before_or_equal:'.Carbon::now('Asia/Dhaka')->addYear()->toDateString()],
            'employees' => ['required', 'array', 'min:1', 'max:500'],
            'employees.*' => ['uuid'],
        ];
    }

    public function attributes(): array
    {
        return ['starts_on' => __('payroll.fields.starts_on'), 'employees' => __('payroll.fields.employees')];
    }
}
