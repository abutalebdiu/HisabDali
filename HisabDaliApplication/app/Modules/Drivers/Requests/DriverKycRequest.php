<?php

namespace App\Modules\Drivers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Drivers\Support\Drivers;

/** M37.02 Why somebody wants to see the whole numbers. Added by hand (batch 21). */
class DriverKycRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['kyc_reason'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) Drivers::setting('reason');

        return ['kyc_reason' => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function messages(): array
    {
        return ['kyc_reason.required' => __('drivers.errors.reason')];
    }

    public function attributes(): array
    {
        return ['kyc_reason' => __('drivers.fields.reason')];
    }
}
