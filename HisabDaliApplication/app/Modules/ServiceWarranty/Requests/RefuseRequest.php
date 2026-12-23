<?php

namespace App\Modules\ServiceWarranty\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceWarranty\Support\WarrantyRules;
use App\Support\FieldRules;

/** M81.13 Why the provider does not come under the warranty: one of the list, and words. Added by hand (batch 24). */
class RefuseRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may answer is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['refuse_words'];
    }

    public function rules(): array
    {
        return ['refuse_reason' => ['required', ...FieldRules::oneOf(WarrantyRules::REFUSE)], 'refuse_words' => ['required', 'min:5', ...FieldRules::longText(300)]];
    }

    public function attributes(): array
    {
        return ['refuse_reason' => __('service_warranty.fields.reason'), 'refuse_words' => __('service_warranty.fields.reason_words')];
    }
}
