<?php

namespace App\Modules\TravelReminders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\TravelReminders\Support\ReminderSettings;
use App\Modules\TravelReminders\Support\TellWords;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M44.06 The days of the notice, the SMS switch, its limits, days and words. Added by hand (batch 28). */
class TravelReminderRequest extends FormRequest
{
    public const TICKS = ['notice', 'visa_ours', 'sms'];

    public const DAYS = ['step_1', 'step_2', 'step_3', 'ending_days', 'departure_days', 'papers_days', 'due_days'];

    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return [...self::DAYS, 'sms_day', 'sms_month'];
    }

    protected function textFields(): array
    {
        return ReminderSettings::WORDS;
    }

    public function rules(): array
    {
        return array_fill_keys(self::TICKS, ['nullable', 'boolean']) + array_fill_keys(self::DAYS, ['nullable', ...FieldRules::count(0, (int) ReminderSettings::get('days_max'))])
            + ['sms_day' => ['required', ...FieldRules::count(1, (int) ReminderSettings::get('sms_day_max'))], 'sms_month' => ['required', ...FieldRules::count(1, (int) ReminderSettings::get('sms_month_max'))]]
            + array_fill_keys(ReminderSettings::WORDS, ['nullable', ...FieldRules::shortText(400)]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $max = (int) ReminderSettings::get('sms_segments');

            foreach (ReminderSettings::WORDS as $field) {
                $text = $this->input($field);
                [$which, $locale] = [substr($field, 0, -3), substr($field, -2)];

                if (! is_string($text) || blank($text) || $v->errors()->has($field)) {
                    continue;
                }
                if (($wrong = TellWords::unknown($which, $text)) !== []) {
                    $v->errors()->add($field, __('travel_reminders.errors.unknown_word', ['words' => implode(', ', array_map(fn ($w) => '{'.$w.'}', $wrong))]));
                } elseif (TellWords::isPrivate($text)) {
                    $v->errors()->add($field, __('travel_reminders.errors.private'));
                } elseif (($parts = TellWords::mostParts(CurrentBusiness::get(), $text, $locale)) > $max) {
                    $v->errors()->add($field, __('travel_reminders.errors.too_long', ['parts' => Display::number($parts), 'max' => Display::number($max)]));
                }
            }
        });
    }

    public function attributes(): array
    {
        return (array) __('travel_reminders.fields');
    }

    /** @return array<string, mixed> as ReminderSettings::save() takes it */
    public function values(): array
    {
        $v = $this->validated();
        $out = ['sms_day' => (int) $v['sms_day'], 'sms_month' => (int) $v['sms_month']];

        foreach (self::TICKS as $key) {
            $out[$key] = (int) $this->boolean($key);
        }

        foreach (self::DAYS as $key) {
            $out[$key] = (int) ($v[$key] ?? 0);
        }

        // The words as the software has them are not kept as own ones.
        foreach (ReminderSettings::WORDS as $field) {
            $out[$field] = filled($v[$field] ?? null) && trim((string) $v[$field]) !== TellWords::start(substr($field, 0, -3), substr($field, -2)) ? $v[$field] : null;
        }

        return $out;
    }
}
