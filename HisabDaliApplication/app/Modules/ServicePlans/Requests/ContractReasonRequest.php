<?php

namespace App\Modules\ServicePlans\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M81.16 A reason in words, which the other side reads. Added by hand (batch 48). */
class ContractReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'min:5', ...FieldRules::shortText(200)]];
    }

    public function attributes(): array
    {
        return (array) __('service_contracts.fields');
    }
}
