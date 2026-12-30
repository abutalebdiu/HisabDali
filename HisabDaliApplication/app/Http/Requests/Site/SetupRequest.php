<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;

/**
 * Sign-up step 3, "শুরু করুন" (PG-W02 first setup): start a business (type
 * and name), only shop, or join a business with an invite code. Sample in
 * MS1a: nothing is created.
 */
class SetupRequest extends FormRequest
{
    public const CHOICES = ['business', 'shop', 'invite'];

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['business_name', 'invite_code'];
    }

    public function rules(): array
    {
        return [
            'choice' => ['required', ...FieldRules::oneOf(self::CHOICES)],
            'type' => ['required_if:choice,business', 'nullable', ...FieldRules::oneOf(BusinessTypeCatalog::openKeys())],
            'business_name' => ['required_if:choice,business', 'nullable', 'min:2', ...FieldRules::shortText(100)],
            // Business area, filled in from the sign-up address and changeable (M03.10); GPS is optional (M03.08).
            'business_district' => ['required_if:choice,business', 'nullable', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'business_upazila' => ['required_if:choice,business', 'nullable', 'string', Upazilas::rule($this->input('business_district'))],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:20.5,26.7'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:88,92.7'],
            'invite_code' => ['required_if:choice,invite', 'nullable', 'regex:/^[A-Za-z0-9-]{6,20}$/'],
        ];
    }

    /** Only a type that is open can be picked (FR-M31.02-02), also when it was shut while the page stood open. */
    public function messages(): array
    {
        return ['type.in' => __('business_types.not_available')];
    }

    public function attributes(): array
    {
        return __('account.fields');
    }
}
