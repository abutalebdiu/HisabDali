<?php

namespace App\Modules\Parties\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Parties\Support\ManualReminder;
use App\Modules\Parties\Support\PartiesSettings;
use App\Support\FieldRules;

/**
 * M10.05 "Send now" (SRS R1 Part 7 §7.1): party_ids[] 1 to 500, the
 * message (dues reminder or statement) and, when sending, the cost the
 * preview showed (cost_seen). Written by hand (no CRUD table behind it).
 * Parties that fail a rule are skipped on the preview, not refused here.
 */
class ReminderSendRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (core.party.reminder.create).
        return true;
    }

    protected function numericFields(): array
    {
        return ['cost_seen'];
    }

    public function rules(): array
    {
        $sending = $this->routeIs('panel.parties.reminder_send');

        return [
            'party_ids' => ['required', 'array', 'min:1', 'max:'.(int) PartiesSettings::get('sms.max_parties')],
            'party_ids.*' => ['required', 'uuid', 'distinct'],
            'template_key' => ['required', ...FieldRules::oneOf(ManualReminder::TEMPLATES)],
            'cost_seen' => $sending ? ['required', ...FieldRules::count(0)] : ['exclude'],
        ];
    }

    public function attributes(): array
    {
        return [
            'party_ids' => __('parties.reminder.fields.party_ids'),
            'party_ids.*' => __('parties.reminder.fields.party_ids'),
            'template_key' => __('parties.reminder.fields.template_key'),
            'cost_seen' => __('parties.reminder.fields.cost_seen'),
        ];
    }

    public function messages(): array
    {
        return ['party_ids.required' => __('parties.reminder.pick_someone')];
    }
}
