<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;

/** M81.03 One district of the provider's areas: the whole of it, some upazilas, or none ("remove"). Added by hand (batch 22). */
class ProviderAreasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['whole' => $this->boolean('whole'), 'remove' => $this->boolean('remove')]);
    }

    public function rules(): array
    {
        return [
            'area_district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'whole' => ['boolean'],
            'remove' => ['boolean'],
            'upazilas' => ['nullable', 'array', 'max:60'],
            'upazilas.*' => ['string', 'max:80', Upazilas::rule($this->input('area_district'))],
        ];
    }

    /** As Providers::setDistrict() takes it. @return list<string>|null */
    public function upazilas(): ?array
    {
        if ($this->validated('remove')) {
            return [];
        }

        return $this->validated('whole') ? null : array_values(array_unique((array) ($this->validated('upazilas') ?? [])));
    }

    public function attributes(): array
    {
        return ['area_district' => __('service_providers.area.pick'), 'upazilas' => __('service_providers.fields.areas'), 'upazilas.*' => __('service_providers.fields.areas')];
    }
}
