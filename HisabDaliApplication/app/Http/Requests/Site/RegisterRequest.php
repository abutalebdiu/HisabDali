<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\AccountSecurity\Support\PasswordRule;
use App\Modules\Privacy\Models\Consent;
use App\Modules\Privacy\Support\Consents;
use App\Modules\Privacy\Support\GuardianFields;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Illuminate\Validation\Validator;

/**
 * Sign-up (PG-W01): the fields, and the code that went to the number by SMS.
 * That a number has an account already is said by the controller, only after
 * its code was right. The business type and plan chosen on the website ride
 * along to step 3.
 *
 * Batch 49 (M26.04): whether somebody is 18 is always asked and never ticked
 * beforehand; under 18 the guardian's name, relation, mobile and the code
 * sent there are needed too. No birthday is asked.
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['otp', 'guardian_otp'];
    }

    protected function mobileFields(): array
    {
        return ['mobile', 'guardian_mobile'];
    }

    protected function textFields(): array
    {
        // Not the upazila (batch 22): cleaning changes how "য়" and "ড়" are kept, and then 84 names of the list were refused.
        return ['name', 'guardian_name'];
    }

    public function rules(): array
    {
        return [
            'mobile' => ['required', ...FieldRules::mobile()],
            'otp' => ['required', 'regex:/^[0-9]{6}$/'],
            'name' => ['required', ...FieldRules::personName()],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'password' => PasswordRule::rules(is_string($this->input('mobile')) ? $this->input('mobile') : null),
            'consent' => ['accepted'],
            // The versions the page showed, "terms:1.0,privacy:1.0" (MSG-M26.04-12).
            'seen' => ['nullable', 'string', 'max:60'],
            'is_minor' => ['required', 'in:0,1'],
            'guardian_otp' => $this->isMinor() ? ['required', 'regex:/^[0-9]{6}$/'] : ['exclude'],
            'type' => ['nullable', ...FieldRules::oneOf(\App\Modules\BusinessTypes\Support\BusinessTypeCatalog::keys())], // only a hint for step 3, which takes open types alone
            'plan' => ['nullable', 'integer', 'min:0', 'max:3'],
        ] + GuardianFields::rules([$this->isMinor() ? 'required' : 'exclude']);
    }

    public function attributes(): array
    {
        return GuardianFields::attributes() + (array) __('account.fields');
    }

    public function messages(): array
    {
        return ['is_minor.required' => __('consents.msg.age_needed'), 'is_minor.in' => __('consents.msg.age_needed')];
    }

    public function isMinor(): bool
    {
        return GuardianFields::saysMinor($this->input('is_minor'));
    }

    /** What stands in the form for "seen": the live versions. */
    public static function versions(): string
    {
        return implode(',', array_map(fn (string $type) => $type.':'.Consents::current($type)[1], Consents::published()));
    }

    /** The codes are looked at last, when nothing else is wrong: a right one is used up. */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $errors = $validator->errors();

                // Nobody agrees to a text that was not on the page.
                if (filled($this->input('seen')) && $this->input('seen') !== self::versions()) {
                    $errors->add('consent', __('consents.msg.version_changed'));
                }

                if ($this->isMinor()) {
                    GuardianFields::sameNumber($this->input('mobile'), $this->input('guardian_mobile')) && $errors->add('guardian_mobile', __('consents.msg.guardian_same_number'));
                    // The guardian's permission is kept with the text it was given for.
                    count(Consents::published()) < count(Consent::REQUIRED) && $errors->add('is_minor', __('consents.msg.no_policy_minor'));
                }

                if ($errors->isNotEmpty()) {
                    return;
                }

                // The own code is only looked at first, so that a wrong code of the guardian does not use it up.
                if ($error = Otp::verify('sign_up', $this->input('mobile'), $this->input('otp'), ! $this->isMinor())) {
                    $errors->add('otp', $error);

                    return;
                }

                if ($this->isMinor()) {
                    if ($error = Otp::verify('guardian_consent', $this->input('guardian_mobile'), $this->input('guardian_otp'))) {
                        $errors->add('guardian_otp', $error);

                        return;
                    }

                    Otp::consume('sign_up', $this->input('mobile'));
                }
            },
        ];
    }
}
