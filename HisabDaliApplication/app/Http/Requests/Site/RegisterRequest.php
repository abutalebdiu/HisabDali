<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use App\Support\Site\SiteContent;

/**
 * Sign-up (PG-W01), sample in MS1a: the fields are checked, nothing is saved
 * and no OTP is sent. The real account comes with M01 after approval.
 * The business type and plan chosen on the website ride along to step 3.
 */
class RegisterRequest extends FormRequest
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

    protected function textFields(): array
    {
        return ['name', 'upazila'];
    }

    public function rules(): array
    {
        return [
            // An account a shop made with a temporary password, not opened yet, doesn't block
            // the sign-up; the controller takes it over only with a verified number (BN-08).
            'mobile' => ['required', ...FieldRules::mobile(), Rule::unique('users', 'mobile')->where(fn ($q) => $q->where(fn ($w) => $w->whereNull('added_by')->orWhere('must_change_password', false)->orWhereNotNull('mobile_verified_at')))],
            'otp' => ['required', 'regex:/^[0-9]{6}$/'],
            'name' => ['required', ...FieldRules::personName()],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'password' => ['required', 'string', 'min:8', 'max:64', 'confirmed'],
            'consent' => ['accepted'],
            'type' => ['nullable', ...FieldRules::oneOf(array_column(SiteContent::businessTypes(), 'code'))],
            'plan' => ['nullable', 'integer', 'min:0', 'max:3'],
        ];
    }

    public function attributes(): array
    {
        return __('account.fields');
    }

    public function messages(): array
    {
        return ['mobile.unique' => __('account.errors.mobile_taken')];
    }
}
