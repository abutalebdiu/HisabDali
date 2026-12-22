<?php

namespace App\Modules\LaunchReview\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaunchReview\Support\LaunchChecks;
use App\Support\FieldRules;

/** M26.05 One point a person looked at: right or not, and what was seen. Added by hand (batch 18). */
class PointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return ['point' => ['required', ...FieldRules::oneOf(LaunchChecks::points())], 'ok' => ['required', 'in:1,0'], 'note' => ['required', ...FieldRules::shortText(500), 'min:10']];
    }

    public function attributes(): array
    {
        return (array) __('launch_review.fields');
    }
}
