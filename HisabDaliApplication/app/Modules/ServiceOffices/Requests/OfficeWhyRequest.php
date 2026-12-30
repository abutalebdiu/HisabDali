<?php

namespace App\Modules\ServiceOffices\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M81.16 A reason in own words: a request refused (may be left out), money taken back, an office paused. Added by hand (batch 48). */
class OfficeWhyRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do it is asked by the route or the page, and again under the lock.
        return true;
    }

    protected function textFields(): array
    {
        return ['why'];
    }

    public function rules(): array
    {
        return ['why' => [$this->route()?->getActionMethod() === 'refuse' ? 'nullable' : 'required', 'min:3', ...FieldRules::shortText(250)]];
    }

    public function attributes(): array
    {
        return (array) __('service_offices.fields');
    }
}
