<?php

namespace App\Modules\LaunchReview\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaunchReview\Models\LaunchFinding;
use App\Modules\LaunchReview\Support\LaunchChecks;
use App\Modules\LaunchReview\Support\LaunchFindings;
use App\Support\FieldRules;

/** M26.05 A finding written by a person, or its owner, day and severity changed. Added by hand (batch 18). */
class FindingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['title', 'detail'];
    }

    public function rules(): array
    {
        $new = $this->isMethod('POST');
        $today = now('Asia/Dhaka');

        return ($new ? [
            'area' => ['required', ...FieldRules::oneOf(array_keys(LaunchChecks::AREAS))],
            'title' => ['required', ...FieldRules::shortText(200), 'min:5'],
            'detail' => ['required', ...FieldRules::longText(4000), 'min:10'],
        ] : []) + [
            'severity' => ['required', ...FieldRules::oneOf(LaunchFinding::SEVERITIES)],
            'owner_id' => ['required', ...FieldRules::oneOf(array_keys(LaunchFindings::owners()))],
            'due_on' => [$new ? 'nullable' : 'required', 'date_format:Y-m-d', 'after_or_equal:'.($new ? $today->toDateString() : '2026-01-01'), 'before_or_equal:'.$today->copy()->addYear()->toDateString()],
        ];
    }

    public function attributes(): array
    {
        return (array) __('launch_review.fields');
    }
}
