<?php

namespace App\Modules\Appointments\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Appointments\Models\Appointment;
use App\Support\FieldRules;

/** M42.02 A step of a visit: with whom it begins, who called it off, why there is no bill. Added by hand (batch 26). */
class StepRequest extends FormRequest
{
    public const STEPS = ['came', 'start', 'done', 'no_show', 'cancel', 'back', 'no_bill'];

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['why'];
    }

    public function rules(): array
    {
        return [
            'staff' => ['nullable', 'array', 'max:20'], 'staff.*' => ['nullable', 'uuid'], 'by' => [$this->route('step') === 'cancel' ? 'required' : 'nullable', ...FieldRules::oneOf(Appointment::CANCELLED_BY)],
            'why' => ['nullable', ...FieldRules::shortText(120)], 'to' => ['nullable', 'in:day,show'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('appointments.fields');
    }
}
