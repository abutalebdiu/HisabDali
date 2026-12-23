<?php

namespace App\Modules\ServiceWarranty\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M81.13 A yes to the list of goods as the page showed it; for the provider with the name of the person. Added by hand (batch 24). */
class AgreeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['person'];
    }

    public function rules(): array
    {
        return ['version' => ['required', ...FieldRules::count(1)], 'person' => $this->routeIs('panel.*') ? ['required', ...FieldRules::personName()] : ['exclude']];
    }

    public function attributes(): array
    {
        return ['person' => __('service_warranty.goods.person')];
    }
}
