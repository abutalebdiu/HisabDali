<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** Log in (PG-W01), sample in MS1a: the fields are checked, no session is opened. */
class LoginRequest extends FormRequest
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
        return [
            'mobile' => ['required', ...FieldRules::mobile()],
            'password' => ['required', 'string', 'min:8', 'max:64'],
        ];
    }

    public function attributes(): array
    {
        return __('account.fields');
    }
}
