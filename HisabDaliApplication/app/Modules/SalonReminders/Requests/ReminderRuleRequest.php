<?php

namespace App\Modules\SalonReminders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonReminders\Models\SalonReminderRule;
use App\Modules\SalonReminders\Support\ReminderSettings;
use App\Support\FieldRules;

/** M42.06 One rule: on or off, how many days or hours, SMS or not, and the words. Added by hand (batch 26). */
class ReminderRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['n'];
    }

    public function rules(): array
    {
        [$least, $most] = (array) ReminderSettings::get('n.'.$this->kind());

        return [
            'n' => $this->kind() === SalonReminderRule::DAY_BEFORE ? ['nullable'] : ['required', ...FieldRules::count((int) $least, (int) $most)],
            'service_id' => ['nullable', 'uuid'], 'is_on' => ['nullable', 'boolean'], 'by_sms' => ['nullable', 'boolean'],
            // Not cleaned like other text: Bangla digits and signs stay as they were typed.
            'text_bn' => ['nullable', ...FieldRules::shortText(400)], 'text_en' => ['nullable', ...FieldRules::shortText(400)],
        ];
    }

    public function attributes(): array
    {
        return array_replace((array) __('salon_reminders.fields'), ['n' => __('salon_reminders.n.'.$this->kind())]);
    }

    /** @return array{n: int, is_on: bool, by_sms: bool, text_bn: ?string, text_en: ?string, service_id: ?string} */
    public function values(): array
    {
        return ['n' => (int) ($this->validated('n') ?: 1), 'is_on' => $this->boolean('is_on'), 'by_sms' => $this->boolean('by_sms'),
            'text_bn' => $this->validated('text_bn'), 'text_en' => $this->validated('text_en'), 'service_id' => $this->validated('service_id') ?: null];
    }

    private function kind(): string
    {
        $ref = (string) $this->route('rule');

        return in_array($ref, SalonReminderRule::SINGLE, true) ? $ref : SalonReminderRule::AFTER_SERVICE;
    }
}
