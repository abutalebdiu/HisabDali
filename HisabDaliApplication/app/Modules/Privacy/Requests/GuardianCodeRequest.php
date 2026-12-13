<?php

namespace App\Modules\Privacy\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Privacy\Models\Consent;
use App\Support\FieldRules;

/**
 * M26.04 Send the guardian's code (purpose guardian_consent). Added by
 * hand. When a guardian is on record the code goes there; otherwise the
 * guardian's name (BR-TXT-06), number (BR-TXT-04, not the person's own:
 * MSG-M26.04-06) and relation are given here.
 */
class GuardianCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && (bool) $this->user()->is_minor;
    }

    protected function mobileFields(): array
    {
        return ['guardian_mobile'];
    }

    protected function textFields(): array
    {
        return ['guardian_name'];
    }

    public function rules(): array
    {
        $required = $this->boolean('new_guardian') ? 'required' : 'nullable';

        return [
            'new_guardian' => ['nullable', 'boolean'],
            'guardian_name' => [$required, ...FieldRules::personName()],
            'guardian_mobile' => [$required, ...FieldRules::mobile()],
            'guardian_relation' => [$required, ...FieldRules::oneOf(Consent::RELATIONS)],
        ];
    }

    public function attributes(): array
    {
        return __('consents.fields');
    }
}
