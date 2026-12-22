<?php

namespace App\Modules\NumberChange\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\AccountSecurity\Support\PasswordRule;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M01.06 After an approved recovery: a fresh code to the new number and a
 * new password, within 7 days (MSG-M01.06-06, BR-M01.06-03). Added by hand.
 * Password rules as on the existing change-password page (8 to 64).
 */
class RecoveryPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['code'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    public function rules(): array
    {
        return [
            'mobile' => ['required', ...FieldRules::mobile()],
            'code' => ['required', 'string'],
            'password' => PasswordRule::rules($this->input('mobile')),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($error = Otp::verify('recovery_reset', $this->input('mobile'), $this->input('code'))) {
                    $validator->errors()->add('code', $error);
                }
            },
        ];
    }

    public function attributes(): array
    {
        return __('number_change.fields');
    }
}
