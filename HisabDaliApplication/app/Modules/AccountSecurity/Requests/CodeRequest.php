<?php

namespace App\Modules\AccountSecurity\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M01.01, M01.02 "কোড পাঠান" on the sign-up and forgotten-password pages: only the number counts yet. Added by hand (batch 19). */
class CodeRequest extends FormRequest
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
        return ['mobile' => ['required', ...FieldRules::mobile()]];
    }

    public function attributes(): array
    {
        return __('account.fields');
    }
}
