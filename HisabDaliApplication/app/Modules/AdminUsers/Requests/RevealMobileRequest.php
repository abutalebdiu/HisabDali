<?php

namespace App\Modules\AdminUsers\Requests;

/**
 * M24.02 "সম্পূর্ণ নম্বর দেখুন" (FR-M24.02-02, OI-55): a reason and, as the
 * step-up, a fresh 6-digit code from the admin's authenticator app
 * (BR-M24.01-02). The code may be typed in Bangla digits.
 */
class RevealMobileRequest extends UserActionRequest
{
    protected function numericFields(): array
    {
        return ['code'];
    }

    public function rules(): array
    {
        $rules = parent::rules();

        if (config('hisabdali.admin_users.reveal_needs_code', true)) {
            $rules['code'] = ['required', 'string', 'regex:/^\d{6}$/'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return parent::attributes() + ['code' => __('users.reveal.code')];
    }
}
