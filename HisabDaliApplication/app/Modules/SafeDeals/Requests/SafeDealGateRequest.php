<?php

namespace App\Modules\SafeDeals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SafeDeals\Models\SafeDealOpinion;
use App\Support\FieldRules;

/** M80.18 The opinion and the written answer a super admin writes down before safe deals open; what may not be missing is asked again by SafeDealGates. Added by hand (batch 48). */
class SafeDealGateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['lawyer', 'words', 'answer_ref'];
    }

    public function rules(): array
    {
        return [
            'lawyer' => ['required', ...FieldRules::shortText(150), 'min:3'], 'opinion_on' => ['required', ...FieldRules::businessDate()], 'words' => ['required', ...FieldRules::longText(2000), 'min:10'],
            'answer_from' => ['required', ...FieldRules::oneOf(SafeDealOpinion::FROM)], 'answer_ref' => ['required', ...FieldRules::shortText(150), 'min:3'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('safe_deals_admin.gate.fields');
    }
}
