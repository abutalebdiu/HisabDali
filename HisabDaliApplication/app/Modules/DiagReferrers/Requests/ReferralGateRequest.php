<?php

namespace App\Modules\DiagReferrers\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M77.03 The opinion an admin writes down before centres may reckon money for referring doctors; what may not be missing is asked again by ReferralGates. Added by hand (batch 45). */
class ReferralGateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['lawyer', 'words'];
    }

    public function rules(): array
    {
        return ['lawyer' => ['required', ...FieldRules::shortText(150), 'min:3'], 'opinion_on' => ['required', ...FieldRules::businessDate()], 'words' => ['required', ...FieldRules::longText(2000), 'min:10']];
    }

    public function attributes(): array
    {
        return (array) __('diag_referral_gates.fields');
    }
}
