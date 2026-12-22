<?php

namespace App\Modules\Drivers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Drivers\Support\Drivers;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M37.02 A driver leaves: the last day and why. Added by hand (batch 21). */
class DriverLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => BanglaInput::digits($this->input('day'))]);
    }

    public function rules(): array
    {
        [$min, $max] = (array) Drivers::setting('reason');

        return ['day' => ['required', ...FieldRules::businessDate()], 'reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function messages(): array
    {
        return ['reason.required' => __('drivers.errors.reason')];
    }

    public function attributes(): array
    {
        return ['day' => __('drivers.fields.day'), 'reason' => __('drivers.fields.reason')];
    }
}
