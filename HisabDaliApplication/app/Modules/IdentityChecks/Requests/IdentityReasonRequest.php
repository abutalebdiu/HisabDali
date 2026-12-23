<?php

namespace App\Modules\IdentityChecks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Support\FieldRules;

/** M80.13 Refusing a check, or ending a mark: a reason of the list, and words for "other". Added by hand (batch 22). */
class IdentityReasonRequest extends FormRequest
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
        return [
            'reason' => ['required', ...FieldRules::oneOf($this->routeIs('admin.identity_checks.end') ? IdentityCheck::END : IdentityCheck::REFUSE)],
            'note' => ['nullable', 'required_if:reason,other', 'min:5', ...FieldRules::shortText(300)],
        ];
    }

    public function messages(): array
    {
        return ['note.required_if' => __('identity_checks.errors.note')];
    }

    public function attributes(): array
    {
        return ['reason' => __('identity_checks.fields.reason'), 'note' => __('identity_checks.fields.note')];
    }
}
