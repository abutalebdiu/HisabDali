<?php

namespace App\Modules\ServiceCatalog\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceClosedArea;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M81.03 Shutting a place for bookings. Added by hand (batch 22). */
class ServiceClosedAreaRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may change services is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        // Not the upazila (batch 22): cleaning changes how "য়" and "ড়" are kept, and then 84 names of the list were refused.
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['nullable', 'string', Upazilas::rule($this->input('district'))],
            'service_category_id' => ['nullable', Rule::in(array_map(strval(...), array_keys(ServiceCategory::options())))],
            'reason' => ['required', 'min:3', ...FieldRules::shortText(250)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && ServiceClosedArea::query()->where('district', $this->input('district'))
                ->where('upazila', $this->input('upazila') ?: null)->where('service_category_id', $this->input('service_category_id') ?: null)->exists()) {
                $validator->errors()->add('district', __('service_catalog.areas.already'));
            }
        }];
    }

    public function attributes(): array
    {
        return __('service_catalog.areas.fields');
    }
}
