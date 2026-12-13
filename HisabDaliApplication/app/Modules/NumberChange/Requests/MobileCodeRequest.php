<?php

namespace App\Modules\NumberChange\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/**
 * M01.06 "Send code" on the change-number page (PG-A60). Added by hand.
 * target "old" sends change_mobile_old to the account's number; "new"
 * sends change_mobile_new to the typed new number.
 */
class MobileCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function mobileFields(): array
    {
        return ['new_mobile'];
    }

    public function rules(): array
    {
        return [
            'target' => ['required', ...FieldRules::oneOf(['old', 'new'])],
            'new_mobile' => ['required_if:target,new', 'nullable', ...FieldRules::mobile()],
        ];
    }

    public function attributes(): array
    {
        return __('number_change.fields');
    }
}
