<?php

namespace App\Modules\ServicePlans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Support\Availability;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M81.16 The day and the slot of a visit: "when" is one free time of the provider, "2027-01-28|11-13". Added by hand (batch 48). */
class ContractVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('when')) && $this->merge(['when' => BanglaInput::digits($this->input('when'))]);
        [$day, $slot] = explode('|', (is_string($this->input('when')) ? $this->input('when') : '').'|');
        $this->merge(['day' => $day, 'slot' => $slot]);
    }

    public function rules(): array
    {
        return [
            'visit' => ['nullable', 'uuid'],
            'when' => ['required', 'string'],
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Availability::firstDay(), 'before_or_equal:'.Availability::lastDay()],
            'slot' => ['required', ...FieldRules::oneOf(Slots::all())],
            'words' => ['nullable', ...FieldRules::longText(300)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_contracts.fields');
    }
}
