<?php

namespace App\Modules\ServiceOffices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Addresses\Requests\AddressRequest;
use App\Modules\ServiceProviders\Requests\ChecksPublicWords;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M81.16 A place of an office: name, district, an upazila of it, and the address line, as a saved address (M03.10). Added by hand (batch 48). */
class OfficePlaceRequest extends FormRequest
{
    use ChecksPublicWords;

    public function authorize(): bool
    {
        // Who may do it is asked by the route or the page, and again under the lock.
        return true;
    }

    protected function textFields(): array
    {
        // Not the upazila: it must stay letter for letter as it stands in the list.
        return ['label', 'address_line'];
    }

    public function rules(): array
    {
        $rules = AddressRequest::fieldRules($this->input('district'));

        return ['label' => ['required', ...FieldRules::shortText(60)], 'district' => $rules['district'], 'upazila' => $rules['upazila'], 'address_line' => $rules['address_line'], 'contact_user_id' => ['nullable', 'uuid']];
    }

    public function after(): array
    {
        // Providers read the name of the place before they say yes.
        return [fn (Validator $v) => $this->checkWords($v, ['label' => false])];
    }

    /** @return array{label: string, district: string, upazila: string, address_line: string, contact_user_id: ?string} */
    public function place(): array
    {
        return ['contact_user_id' => $this->validated('contact_user_id') ?: null] + $this->safe()->only(['label', 'district', 'upazila', 'address_line']);
    }

    public function attributes(): array
    {
        return (array) __('service_offices.fields');
    }
}
