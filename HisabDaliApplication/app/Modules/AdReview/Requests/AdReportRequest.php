<?php

namespace App\Modules\AdReview\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AdReview\Models\AdReport;
use App\Support\FieldRules;

/** M80.08 Tell us what is wrong with an ad. Added by hand (batch 20). */
class AdReportRequest extends FormRequest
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
        return ['reason' => ['required', ...FieldRules::oneOf(AdReport::REASONS)], 'note' => ['nullable', 'required_if:reason,other', 'string', 'min:5', 'max:500']];
    }

    public function messages(): array
    {
        return ['reason.required' => __('ad_review.errors.report_reason'), 'note.required_if' => __('ad_review.errors.report_note')];
    }

    public function attributes(): array
    {
        return ['reason' => __('ad_review.report.reason'), 'note' => __('ad_review.report.note')];
    }
}
