<?php

namespace App\Modules\OnlinePayments\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M18.03 An admin's decision about a payment in review. Added by hand (batch 15). */
class DecisionRequest extends FormRequest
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
        return ['decision' => ['required', ...FieldRules::oneOf(['paid', 'not_paid'])], 'note' => ['required', ...FieldRules::shortText(300), 'min:5']];
    }

    public function attributes(): array
    {
        return ['decision' => __('online_payment.fields.decision'), 'note' => __('online_payment.fields.note')];
    }
}
