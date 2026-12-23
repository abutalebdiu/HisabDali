<?php

namespace App\Modules\Addresses\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Addresses\Support\AddressSettings;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;

/**
 * M03.10 A saved address: its name, district, an upazila of that district
 * (MSG-M03.10-01) and the address line. In the shape of "php artisan hisab:crud
 * addresses", written by hand (batch 13). Digits in the line stay as typed.
 */
class AddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function textFields(): array
    {
        // Not the upazila (batch 22): cleaning changes how "য়" and "ড়" are kept, and then 84 names of the list were refused.
        return ['label', 'address_line'];
    }

    /** Rules shared with the JSON API; $partial = only the keys sent are checked (PATCH). */
    public static function fieldRules(mixed $district, bool $partial = false): array
    {
        $need = $partial ? ['sometimes', 'required'] : ['required'];
        [$min, $max] = (array) AddressSettings::get('line');

        return [
            'label' => [...$need, ...FieldRules::shortText((int) AddressSettings::get('label_max'))],
            'district' => [...$need, ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => [...$need, 'string', Upazilas::rule($district)],
            'address_line' => [...$need, 'min:'.$min, ...FieldRules::longText($max)],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    public function rules(): array
    {
        return self::fieldRules($this->input('district'));
    }

    public function attributes(): array
    {
        return __('addresses.fields');
    }

    /** @return array{label: string, district: string, upazila: string, address_line: string} */
    public function address(): array
    {
        return $this->safe()->only(['label', 'district', 'upazila', 'address_line']);
    }
}
