<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Modules\Privacy\Support\GuardianFields;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M26.04 On sign-up: send the code to the guardian of somebody under 18. The person's own number may still be empty. Added by hand (batch 49). */
class GuardianCodeAtSignUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['mobile', 'guardian_mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'guardian_name'];
    }

    public function rules(): array
    {
        return ['mobile' => ['nullable', ...FieldRules::mobile()], 'name' => ['nullable', ...FieldRules::personName()]] + GuardianFields::rules(['required']);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (GuardianFields::sameNumber($this->input('mobile'), $this->input('guardian_mobile'))) {
                $validator->errors()->add('guardian_mobile', __('consents.msg.guardian_same_number'));
            }
        }];
    }

    public function attributes(): array
    {
        return GuardianFields::attributes() + (array) __('account.fields');
    }
}
