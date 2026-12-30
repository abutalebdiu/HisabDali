<?php

namespace App\Modules\Parties\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Parties\Support\PartiesSettings;
use App\Support\FieldRules;

/**
 * M10.05 Owner's dues-reminder settings (SRS R1 Part 7 §7.1 business
 * settings): dues_reminder.* and monthly_statement.*. Written by hand.
 * "১৫" is stored 15; day of month 1–28 so every month has it.
 */
class ReminderSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (core.party.reminder.update, owner).
        return true;
    }

    protected function numericFields(): array
    {
        return ['day_of_month', 'min_age_days', 'min_amount', 'repeat_days'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge(['enabled' => $this->boolean('enabled'), 'statement_enabled' => $this->boolean('statement_enabled')]);
    }

    public function rules(): array
    {
        [$d1, $d2] = PartiesSettings::range('reminder_ranges.day_of_month');
        [$a1, $a2] = PartiesSettings::range('reminder_ranges.min_age_days');
        [$r1, $r2] = PartiesSettings::range('reminder_ranges.repeat_days');

        return [
            'enabled' => ['boolean'],
            'mode' => ['exclude_unless:enabled,true', 'required', ...FieldRules::oneOf(['day_of_month', 'aged'])],
            'day_of_month' => ['exclude_unless:mode,day_of_month', 'required', ...FieldRules::count($d1, $d2)],
            'min_age_days' => ['exclude_unless:mode,aged', 'required', ...FieldRules::count($a1, $a2)],
            'min_amount' => ['exclude_unless:enabled,true', 'required', ...FieldRules::money()],
            'repeat_days' => ['exclude_unless:enabled,true', 'required', ...FieldRules::count($r1, $r2)],
            'statement_enabled' => ['boolean'],
            // Batch 50: also without the month-end statement, for one sent by hand.
            'statement_channel' => ['nullable', 'required_if:statement_enabled,true', ...FieldRules::oneOf(['sms', 'link'])],
        ];
    }

    public function attributes(): array
    {
        return __('parties.reminder_settings.fields');
    }
}
