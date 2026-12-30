<?php

namespace App\Modules\MedReturns\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** Validation for M83.04: why a paper or an answer is taken back. Added by hand (batch 46). */
class TakeBackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route asks (permission middleware)
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'min:10', ...FieldRules::shortText(200)]];
    }

    public function attributes(): array
    {
        return ['reason' => __('med_returns.fields.reason')];
    }
}
