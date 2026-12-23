<?php

namespace App\Modules\PressDeliveries\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PressDeliveries\Models\PressDelivery;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\FieldRules;

/** M46.03 What went out of a job. How much is left and what is owed are asked by Deliveries. Added by hand (batch 29). */
class DeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['pieces', 'packets'];
    }

    protected function textFields(): array
    {
        return ['taken_by', 'courier_no', 'place', 'note'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'given_on' => ['required', ...FieldRules::businessDate()],
            'pieces' => ['required', ...FieldRules::count(1, (int) PressSettings::get('quantity_max'))],
            'packets' => ['nullable', ...FieldRules::count(1, 100000)],
            'way' => ['required', ...FieldRules::oneOf(PressDelivery::WAYS)],
            'taken_by' => ['nullable', ...FieldRules::shortText(100)],
            'courier_no' => ['nullable', ...FieldRules::shortText(80)],
            'place' => ['nullable', ...FieldRules::shortText(200)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'last' => ['nullable', 'boolean'],
            'over_yes' => ['nullable', 'boolean'],
            'due_yes' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('press_deliveries.fields');
    }
}
