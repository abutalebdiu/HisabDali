<?php

namespace App\Modules\AdReview\Requests;

use App\Http\Requests\FormRequest;

/** M80.08 Why something about a person is lifted before its time. Added by hand (batch 20). */
class AdLiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['lift_reason'];
    }

    public function rules(): array
    {
        return ['lift_reason' => ['required', 'string', 'min:5', 'max:400']];
    }

    public function attributes(): array
    {
        return ['lift_reason' => __('ad_review.person.lift_reason')];
    }
}
