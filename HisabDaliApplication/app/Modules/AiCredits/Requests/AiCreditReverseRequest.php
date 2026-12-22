<?php

namespace App\Modules\AiCredits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AiCredits\Support\AiCreditSettings as S;
use App\Support\FieldRules;

/** M32.07 Taking back a paid order whose money was not there: a reason the owner sees. Added by hand. */
class AiCreditReverseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reverse_reason'];
    }

    public function rules(): array
    {
        [$min, $max] = S::range('reason');

        return ['reverse_reason' => ['required', ...FieldRules::shortText($max), 'min:'.$min]];
    }

    public function attributes(): array
    {
        return ['reverse_reason' => __('ai_credit_payments.reverse_reason')];
    }
}
