<?php

namespace App\Modules\LaunchReview\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M26.05 A step of a finding, with what was done or seen. Added by hand (batch 18). */
class NoteRequest extends FormRequest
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
        return ['note' => ['required', ...FieldRules::shortText(1000), 'min:10']];
    }

    public function attributes(): array
    {
        return (array) __('launch_review.fields');
    }
}
