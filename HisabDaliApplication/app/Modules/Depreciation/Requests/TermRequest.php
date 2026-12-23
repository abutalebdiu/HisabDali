<?php

namespace App\Modules\Depreciation\Requests;

use App\Http\Requests\FormRequest;

/** M33.05 Another rule for an asset. Added by hand (batch 25). */
class TermRequest extends FormRequest
{
    use RuleFields;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rate', 'years', 'residual', 'opening'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return $this->ruleRules() + ['agreed' => ['accepted']];
    }

    /** @return array<string, mixed> as Books::change() takes it */
    public function details(): array
    {
        return $this->rule();
    }

    public function messages(): array
    {
        return ['agreed.accepted' => __('depreciation.errors.agree')];
    }

    public function attributes(): array
    {
        return (array) __('depreciation.fields');
    }
}
