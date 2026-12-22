<?php

namespace App\Modules\Hr\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hr\Support\HrSettings;
use App\Support\FieldRules;

/** M79.01 On leave, back, left or works here again. Added by hand (batch 18). */
class EmployeeMoveRequest extends FormRequest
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
        [$min, $max] = (array) HrSettings::get('reason');

        return [
            'action' => ['required', ...FieldRules::oneOf(['leave', 'back', 'left', 'again'])],
            'day' => ['required', ...FieldRules::businessDate()],
            'reason' => ['nullable', 'required_if:action,left', 'string', 'min:'.$min, 'max:'.$max],
        ];
    }

    public function messages(): array
    {
        return ['reason.required_if' => __('hr.errors.reason_needed')];
    }

    public function attributes(): array
    {
        return ['day' => __('hr.move.day'), 'reason' => __('hr.fields.reason')];
    }
}
