<?php

namespace App\Modules\Business\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Business;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Illuminate\Validation\Validator;

/**
 * M02.01 Edit business details (PG-A61 / PG-W21 "ব্যবসার তথ্য").
 * The business type never changes (FR-M02.01-06), so it is not a field here.
 */
class BusinessProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lat', 'lng'];
    }

    protected function mobileFields(): array
    {
        return [];
    }

    protected function textFields(): array
    {
        // Not the upazila (batch 22): cleaning changes how "য়" and "ড়" are kept, and then 84 names of the list were refused.
        return ['name', 'address'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'address' => ['nullable', ...FieldRules::shortText(250)],
            'lat' => ['nullable', 'numeric', 'between:20.5,26.7', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:88,92.7', 'required_with:lat'],
            'document_language' => ['required', ...FieldRules::oneOf(['bn', 'en'])],
            'reversal_needs_owner_approval' => ['boolean'],
            'low_stock_alert' => ['boolean'],
        ];
    }

    /** BR-M02.01-02: one owner can't have two open businesses with the same name. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('name')) {
                    return;
                }

                $business = CurrentBusiness::get();
                $name = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $this->input('name'))));

                $taken = Business::query()
                    ->where('owner_id', $business->owner_id)
                    ->where('status', '!=', 'closed')
                    ->whereKeyNot($business->getKey())
                    ->get(['name'])
                    ->contains(fn ($other) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($other->name))) === $name);

                if ($taken) {
                    $validator->errors()->add('name', __('business.name_taken'));
                }
            },
        ];
    }

    public function attributes(): array
    {
        return __('business.fields');
    }
}
