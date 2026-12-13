<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** Forgot password (PG-W24), sample in MS1a: mobile, the OTP and the new password are checked; nothing changes. */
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
            'password' => ['required', 'string', 'min:8', 'max:64', 'confirmed'],
        ];
    }

    public function attributes(): array
    {
        return __('account.fields');
    }
}
