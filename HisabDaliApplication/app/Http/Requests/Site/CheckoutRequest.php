<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;

/**
 * Sample checkout form (PG-W34). Same field rules as the rest of HisabDali.
 * The district is one of the 64 and sets the delivery charge (M19.08).
 */
class CheckoutRequest extends FormRequest
{
    public const PAYMENTS = ['cod', 'bkash', 'nagad', 'card'];

    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'thana', 'address', 'note'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', ...FieldRules::personName()],
            'mobile' => ['required', ...FieldRules::mobile()],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'thana' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'address' => ['required', ...FieldRules::longText(300)],
            'note' => ['nullable', ...FieldRules::longText(300)],
            'payment' => ['required', ...FieldRules::oneOf(self::PAYMENTS)],
        ];
    }

    public function attributes(): array
    {
        return __('site.checkout.fields');
    }
}
