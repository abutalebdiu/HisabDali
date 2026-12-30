<?php

namespace App\Modules\GarageReminders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageReminders\Support\Reminders;
use App\Support\FieldRules;

/** M84.05 The next service of a vehicle, new or changed. Added by hand (batch 47). */
class GarageReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['days', 'km', 'at_km'];
    }

    protected function textFields(): array
    {
        return ['work'];
    }

    public function rules(): array
    {
        $rules = Reminders::rowRules();

        // A day that stands already may stay, though it has passed (Reminders::write looks at it).
        return ['form_key' => ['required', 'uuid'], 'vehicle_id' => ['nullable', 'uuid'], 'work' => ['required', ...FieldRules::shortText(120)], 'at_km' => ['nullable', ...FieldRules::count(1, 9999999)]]
            + ($this->isMethod('PUT') ? ['on' => ['nullable', ...FieldRules::planDate()]] : []) + $rules;
    }

    public function attributes(): array
    {
        return (array) __('garage_reminders.fields');
    }
}
