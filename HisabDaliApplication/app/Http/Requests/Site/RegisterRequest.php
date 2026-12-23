<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\AccountSecurity\Support\PasswordRule;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use App\Support\Site\SiteContent;
use Illuminate\Validation\Validator;

/**
 * Sign-up (PG-W01): the fields, and the code that went to the number by SMS.
 * That a number has an account already is said by the controller, only after
 * its code was right. The business type and plan chosen on the website ride
 * along to step 3.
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
        // Not the upazila (batch 22): cleaning changes how "য়" and "ড়" are kept, and then 84 names of the list were refused.
        return ['name'];
    }

    public function rules(): array
    {
        return [
            'mobile' => ['required', ...FieldRules::mobile()],
            'otp' => ['required', 'regex:/^[0-9]{6}$/'],
            'name' => ['required', ...FieldRules::personName()],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'password' => PasswordRule::rules($this->input('mobile')),
            'consent' => ['accepted'],
            'type' => ['nullable', ...FieldRules::oneOf(array_column(SiteContent::businessTypes(), 'code'))],
            'plan' => ['nullable', 'integer', 'min:0', 'max:3'],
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
                if ($validator->errors()->isEmpty() && ($error = Otp::verify('sign_up', $this->input('mobile'), $this->input('otp')))) {
                    $validator->errors()->add('otp', $error);
                }
            },
        ];
    }
}
