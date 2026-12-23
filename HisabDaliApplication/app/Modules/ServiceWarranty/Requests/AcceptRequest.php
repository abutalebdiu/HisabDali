<?php

namespace App\Modules\ServiceWarranty\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Support\FieldRules;

/** M81.13 The day and the slot of a free visit; whether they fit is decided in Claims. Added by hand (batch 24). */
class AcceptRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may answer is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['visit_day'];
    }

    public function rules(): array
    {
        return ['visit_day' => ['required', 'date_format:Y-m-d'], 'visit_slot' => ['required', ...FieldRules::oneOf(Slots::all())]];
    }

    public function attributes(): array
    {
        return ['visit_day' => __('service_warranty.fields.day'), 'visit_slot' => __('service_warranty.fields.slot')];
    }
}
