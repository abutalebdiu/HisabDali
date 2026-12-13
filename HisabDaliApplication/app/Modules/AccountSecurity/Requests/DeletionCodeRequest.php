<?php

namespace App\Modules\AccountSecurity\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/**
 * M01.05 "কোড পাঠান" before deleting an account (OTP purpose
 * delete_account). Added by hand. Signed in: the code goes to the
 * account's own number, nothing is typed. Signed out (public page PG-W22):
 * the person types the number.
 */
class DeletionCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    public function rules(): array
    {
        return $this->user() ? [] : ['mobile' => ['required', ...FieldRules::mobile()]];
    }

    public function attributes(): array
    {
        return ['mobile' => __('account_deletion.fields.mobile')];
    }

    /** The number the code goes to. */
    public function mobile(): string
    {
        return (string) ($this->user()?->mobile ?? $this->validated('mobile'));
    }
}
