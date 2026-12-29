<?php

namespace App\Modules\EventBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EventBookings\Support\EventSettings;
use App\Support\FieldRules;

/** M68.01 Settings of the calendar, and one day that is shut or open again. Added by hand (batch 40). */
class EventSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['outside_most', 'remind_days'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        if ($this->routeIs('panel.event_bookings.shut')) {
            return ['day' => ['required', 'date_format:Y-m-d'], 'words' => ['nullable', ...FieldRules::shortText(80)], 'open' => ['nullable', 'boolean']];
        }

        return ['outside_most' => ['nullable', ...FieldRules::count(0, (int) EventSettings::get('outside_most_max'))], 'remind_days' => ['nullable', ...FieldRules::count(0, (int) EventSettings::get('remind_days_max'))]];
    }

    public function attributes(): array
    {
        return (array) __('event_bookings.fields');
    }
}
