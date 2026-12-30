<?php

namespace App\Modules\Privacy\Requests;

use App\Http\Requests\FormRequest;
use App\Http\Requests\Site\RegisterRequest;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\Privacy\Support\Consents;
use App\Modules\Privacy\Support\GuardianFields;
use Illuminate\Validation\Validator;

/**
 * M26.04 The page before the account (batch 49). What has to be filled in is
 * what the person is asked now (Consents::needs), whatever the form sent: the
 * box for new texts, the answer about the age, or the guardian and the code.
 * Somebody who says that they are under 18 is asked for the guardian next, so
 * the box waits until then. Added by hand.
 */
class FirstAskRequest extends FormRequest
{
    /** @var array{policies: list<string>, age: bool, guardian: bool}|null */
    private ?array $needs = null;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function numericFields(): array
    {
        return ['guardian_otp'];
    }

    protected function mobileFields(): array
    {
        return ['guardian_mobile'];
    }

    protected function textFields(): array
    {
        return ['guardian_name'];
    }

    /** @return array{policies: list<string>, age: bool, guardian: bool} */
    public function needs(): array
    {
        return $this->needs ??= Consents::needs($this->user());
    }

    public function saysMinor(): bool
    {
        return $this->needs()['age'] && GuardianFields::saysMinor($this->input('is_minor'));
    }

    public function rules(): array
    {
        $needs = $this->needs();

        return ['seen' => ['nullable', 'string', 'max:60']]
            + ($needs['age'] ? ['is_minor' => ['required', 'in:0,1']] : [])
            + ($needs['policies'] !== [] && ! $this->saysMinor() ? ['accept' => ['accepted']] : [])
            + ($needs['guardian'] ? GuardianFields::rules(['required']) + ['guardian_otp' => ['required', 'regex:/^[0-9]{6}$/']] : []);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $errors = $validator->errors();
            $needs = $this->needs();

            if ($needs['policies'] !== [] && filled($this->input('seen')) && $this->input('seen') !== RegisterRequest::versions()) {
                $errors->add('accept', __('consents.msg.version_changed'));
            }

            if (! $needs['guardian']) {
                return;
            }

            if (GuardianFields::sameNumber($this->user()->mobile, $this->input('guardian_mobile'))) {
                $errors->add('guardian_mobile', __('consents.msg.guardian_same_number'));
            }

            if ($errors->isEmpty() && ($error = Otp::verify('guardian_consent', $this->input('guardian_mobile'), $this->input('guardian_otp')))) {
                $errors->add('guardian_otp', $error);
            }
        }];
    }

    public function messages(): array
    {
        return ['accept.accepted' => __('consents.msg.accept_needed'), 'is_minor.required' => __('consents.msg.age_needed'), 'is_minor.in' => __('consents.msg.age_needed')];
    }

    public function attributes(): array
    {
        return GuardianFields::attributes() + ['accept' => __('consents.accept_label')];
    }
}
