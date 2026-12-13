<?php

namespace App\Modules\SystemHealth\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SystemHealth\Support\DateTimeInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/**
 * M26.03 alert actions on PG-D23 "সতর্কতা" (item 2 "Alert actions"). Added by hand:
 *  - action: acknowledge, silence, end_silence or resolve ("ঘটনা খুলুন" opens M26.08's page);
 *  - note 10 to 500 characters, needed for silence and resolve (MSG-M26.03-06);
 *  - silence_until after now and at most monitor.silence_max_hours ahead
 *    (checked by AlertService, MSG-M26.03-07); Bangla digits accepted;
 *  - version: the alert's version the admin saw (FR-ID-05).
 */
class AlertActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['version'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->has('silence_until')) {
            $this->merge(['silence_until' => DateTimeInput::normalise($this->input('silence_until'))]);
        }
    }

    public function rules(): array
    {
        $needsNote = in_array($this->input('action'), ['silence', 'resolve'], true);

        return [
            'action' => ['required', ...FieldRules::oneOf(['acknowledge', 'silence', 'end_silence', 'resolve'])],
            'note' => [$needsNote ? 'required' : 'nullable', ...FieldRules::shortText(500), 'min:10'],
            'silence_until' => [$this->input('action') === 'silence' ? 'required' : 'nullable', 'date_format:Y-m-d H:i:s'],
            'version' => ['required', ...FieldRules::count(1)],
        ];
    }

    public function messages(): array
    {
        return [
            'note.required' => __('system_health.msg.note_required'),
            'note.min' => __('system_health.msg.note_required'),
        ];
    }

    public function silenceUntil(): ?CarbonImmutable
    {
        $value = $this->validated('silence_until');

        return is_string($value) && $value !== '' ? CarbonImmutable::createFromFormat('Y-m-d H:i:s', $value, DateTimeInput::ZONE)->setTimezone((string) config('app.timezone', 'UTC')) : null;
    }

    public function attributes(): array
    {
        return [
            'action' => __('system_health.alerts.action'),
            'note' => __('system_health.alerts.note'),
            'silence_until' => __('system_health.alerts.silence_until'),
        ];
    }
}
