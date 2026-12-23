<?php

namespace App\Modules\FarmKnowledge\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M27.03 "Something is wrong here", in a farmer's words. Added by hand (batch 25). */
class KnowledgeReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['text'];
    }

    public function rules(): array
    {
        return ['text' => ['required', ...FieldRules::longText(1000), 'min:5']];
    }

    public function attributes(): array
    {
        return ['text' => __('farm_knowledge.report.text')];
    }
}
