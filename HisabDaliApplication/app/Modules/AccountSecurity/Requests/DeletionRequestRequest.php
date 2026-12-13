<?php

namespace App\Modules\AccountSecurity\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AccountSecurity\Support\Otp;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M01.05 Delete account (PG-A68 in the app, PG-W22 on the public web page).
 * Added by hand. Fields from SRS M01.05 §2: the code (OTP purpose
 * delete_account, standing in for verification_token), an optional reason
 * and the confirm text "মুছে ফেলুন" or "delete", trimmed before comparing
 * (MSG-M01.05-07). Signed out, the number is typed too. The code is checked
 * last, so a wrong confirm text does not use up a try.
 */
class DeletionRequestRequest extends FormRequest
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

    protected function textFields(): array
    {
        return ['confirm_text'];
    }

    public function rules(): array
    {
        return ($this->user() ? [] : ['mobile' => ['required', ...FieldRules::mobile()]]) + [
            'code' => ['required', 'string'],
            'reason' => ['nullable', ...FieldRules::oneOf(DeletionRequest::REASONS)],
            'confirm_text' => ['required', 'string', 'max:30'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if (! AccountDeletion::confirmed($this->input('confirm_text'))) {
                    $validator->errors()->add('confirm_text', __('account_deletion.msg.confirm_text'));

                    return;
                }

                if ($error = Otp::verify('delete_account', $this->mobile(), $this->input('code'))) {
                    $validator->errors()->add('code', $error);
                }
            },
        ];
    }

    public function attributes(): array
    {
        return __('account_deletion.fields');
    }

    public function mobile(): string
    {
        return (string) ($this->user()?->mobile ?? $this->input('mobile'));
    }
}
