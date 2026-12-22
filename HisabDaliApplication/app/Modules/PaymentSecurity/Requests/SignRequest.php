<?php

namespace App\Modules\PaymentSecurity\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PaymentSecurity\Support\PaymentSecurity;
use App\Support\FieldRules;

/** M26.09 A point signed: which, for which company, the day it was done, what was seen, and a fresh authenticator code. Added by hand (batch 16). */
class SignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['code'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // One list on the page: "agreement:bkash", "legal".
        if (is_string($this->input('what'))) {
            [$point, $gateway] = array_pad(explode(':', $this->input('what'), 2), 2, null);
            $this->merge(['point' => $point, 'gateway' => $gateway]);
        }
    }

    public function rules(): array
    {
        return [
            'point' => ['required', ...FieldRules::oneOf(array_keys(PaymentSecurity::POINTS))],
            'gateway' => ['nullable', ...FieldRules::oneOf(PaymentSecurity::scope()->pluck('key')->all())],
            'done_on' => ['required', 'date_format:Y-m-d', 'after:2020-01-01', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
            'note' => ['required', ...FieldRules::shortText(500), 'min:10'],
            'code' => ['required', 'string', 'max:20'],
        ];
    }

    public function attributes(): array
    {
        return ['point' => __('payment_security.fields.point'), 'gateway' => __('payment_security.fields.gateway'), 'done_on' => __('payment_security.fields.done_on'), 'note' => __('payment_security.fields.note'), 'code' => __('system_health.restore.code')];
    }
}
