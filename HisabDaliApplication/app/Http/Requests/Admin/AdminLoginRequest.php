<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** Admin sign-in, step 1 (PG-D01): mobile and password. */
class AdminLoginRequest extends FormRequest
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
            'password' => ['required', 'string', 'max:64'],
        ];
    }

    public function attributes(): array
    {
        return ['mobile' => __('admin_auth.mobile'), 'password' => __('admin_auth.password')];
    }
}
