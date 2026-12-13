<?php

namespace App\Modules\NumberChange\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/**
 * M01.06 Public recovery page: send a code to the number the person holds
 * now. Added by hand. for = recover (change_mobile_new to the new number),
 * release (number_release to the recycled number) or password
 * (recovery_reset after approval).
 */
class RecoveryCodeRequest extends FormRequest
{
    public const PURPOSES = ['recover' => 'change_mobile_new', 'release' => 'number_release', 'password' => 'recovery_reset'];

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
            'for' => ['required', ...FieldRules::oneOf(array_keys(self::PURPOSES))],
            'mobile' => ['required', ...FieldRules::mobile()],
        ];
    }

    public function purpose(): string
    {
        return self::PURPOSES[$this->input('for')];
    }

    public function attributes(): array
    {
        return __('number_change.fields');
    }
}
