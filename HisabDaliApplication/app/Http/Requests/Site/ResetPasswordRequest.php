<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\AccountSecurity\Support\PasswordRule;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** Forgot password (PG-W24, M01.02): the number, the code that went to it by SMS, and the new password. */
class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['otp'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    public function rules(): array
    {
        return [
            'mobile' => ['required', ...FieldRules::mobile()],
            'otp' => ['required', 'regex:/^[0-9]{6}$/'],
            'password' => PasswordRule::rules($this->input('mobile')),
        ];
    }

    public function attributes(): array
    {
        return __('account.fields');
    }

    /** The code is looked at last, when nothing else is wrong: a right one is used up. */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && ($error = Otp::verify('password_reset', $this->input('mobile'), $this->input('otp')))) {
                    $validator->errors()->add('otp', $error);
                }
            },
        ];
    }
}
