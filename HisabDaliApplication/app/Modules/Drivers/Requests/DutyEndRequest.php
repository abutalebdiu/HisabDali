<?php

namespace App\Modules\Drivers\Requests;

use App\Http\Requests\FormRequest;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M37.03 The last day of a duty. Added by hand (batch 21). */
class DutyEndRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['day' => BanglaInput::digits($this->input('day'))]);
    }

    public function rules(): array
    {
        return ['day' => ['required', ...FieldRules::planDate()]];
    }

    public function attributes(): array
    {
        return ['day' => __('vehicle_duties.fields.day')];
    }
}
