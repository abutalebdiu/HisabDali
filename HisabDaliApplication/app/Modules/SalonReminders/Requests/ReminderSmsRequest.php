<?php

namespace App\Modules\SalonReminders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonReminders\Support\ReminderSettings;
use App\Support\FieldRules;

/** M42.06 The SMS switch and its limits. Added by hand (batch 26). */
class ReminderSmsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['sms_day', 'sms_month'];
    }

    public function rules(): array
    {
        return ['sms' => ['nullable', 'boolean'], 'sms_day' => ['required', ...FieldRules::count(1, (int) ReminderSettings::get('sms_day_max'))], 'sms_month' => ['required', ...FieldRules::count(1, (int) ReminderSettings::get('sms_month_max'))]];
    }

    public function attributes(): array
    {
        return (array) __('salon_reminders.fields');
    }

    /** @return array{sms: int, sms_day: int, sms_month: int} */
    public function values(): array
    {
        return ['sms' => (int) $this->boolean('sms'), 'sms_day' => (int) $this->validated('sms_day'), 'sms_month' => (int) $this->validated('sms_month')];
    }
}
