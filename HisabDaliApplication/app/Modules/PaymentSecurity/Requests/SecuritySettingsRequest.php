<?php

namespace App\Modules\PaymentSecurity\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PaymentSecurity\Support\SecuritySettings;
use App\Support\FieldRules;

/** M26.09 How long a passed test and a signature count, with a reason and a fresh authenticator code. Added by hand (batch 16). */
class SecuritySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['valid_days', 'sign_days', 'code'];
    }

    protected function textFields(): array
    {
        return ['change_reason'];
    }

    public function rules(): array
    {
        return [
            'valid_days' => ['required', ...FieldRules::count(...(array) SecuritySettings::get('valid_range'))],
            'sign_days' => ['required', ...FieldRules::count(...(array) SecuritySettings::get('sign_range'))],
            'change_reason' => ['required', ...FieldRules::shortText(200), 'min:3'],
            'code' => ['required', 'string', 'max:20'],
        ];
    }

    public function attributes(): array
    {
        return ['valid_days' => __('payment_security.fields.valid_days'), 'sign_days' => __('payment_security.fields.sign_days'), 'change_reason' => __('payment_security.fields.change_reason'), 'code' => __('system_health.restore.code')];
    }
}
