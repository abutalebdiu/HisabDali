<?php

namespace App\Modules\Privacy\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Privacy\Support\GuardianFields;

/** M26.04 Send the code to the guardian from the page before the account; only for somebody who said they are under 18. Added by hand (batch 49). */
class FirstAskCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_minor;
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
        return GuardianFields::rules(['required']);
    }

    public function attributes(): array
    {
        return GuardianFields::attributes();
    }
}
