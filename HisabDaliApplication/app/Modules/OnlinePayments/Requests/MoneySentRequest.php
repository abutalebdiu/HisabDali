<?php

namespace App\Modules\OnlinePayments\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M18.04 The provider sent money: its reference and the day. Added by hand (batch 15). */
class MoneySentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reference'];
    }

    public function rules(): array
    {
        return [
            'reference' => ['required', ...FieldRules::shortText(100), 'min:4'],
            'sent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dhaka')->toDateString(), 'after:'.now('Asia/Dhaka')->subDays(60)->toDateString()],
        ];
    }

    public function attributes(): array
    {
        return ['reference' => __('online_payment.fields.reference'), 'sent_on' => __('online_payment.fields.sent_on')];
    }
}
