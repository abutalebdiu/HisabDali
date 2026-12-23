<?php

namespace App\Modules\IdentityChecks\Requests;

use App\Http\Requests\FormRequest;
use App\Support\Security\SensitiveFields;

/** M80.13 Giving the mark: the admin types the number that stands on the picture of the NID, and says that the face is the same. Added by hand (batch 22). */
class IdentityVerifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $typed = is_string($this->input('nid_no')) ? str_replace(['-', '.', ' ', "\u{00A0}"], '', (string) SensitiveFields::normalize('text', $this->input('nid_no'))) : null;
        $this->merge(['nid_no' => $typed, 'same_person' => $this->boolean('same_person')]);
    }

    public function rules(): array
    {
        return ['nid_no' => ['required', 'string', IdentitySendRequest::nidRule()], 'same_person' => ['accepted']];
    }

    public function messages(): array
    {
        return ['nid_no.regex' => IdentitySendRequest::nidWords(), 'same_person.accepted' => __('identity_checks.errors.same_person')];
    }

    public function attributes(): array
    {
        return ['nid_no' => __('identity_checks.fields.nid')];
    }
}
