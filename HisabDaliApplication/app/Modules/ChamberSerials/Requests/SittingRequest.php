<?php

namespace App\Modules\ChamberSerials\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\Operations\Support\ScheduleRules;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/** M76.01 A sitting of every week: days, from, until, at most how many, minutes for one patient. What does not fit is said by Support\Hours. Added by hand (batch 44). */
class SittingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['from', 'until', 'max', 'minutes'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $day = fn (string $k) => is_string($v = $this->input($k)) ? trim((string) BanglaInput::digits($v)) : $v;
        $this->merge(['starts_on' => $day('starts_on'), 'ends_on' => $day('ends_on')]);
    }

    public function rules(): array
    {
        $now = CarbonImmutable::now('Asia/Dhaka');

        return [
            'weekdays' => ['required', 'array', 'max:7'],
            'weekdays.*' => ['string', Rule::in(ScheduleRules::WEEKDAYS)],
            'from' => ['required', 'date_format:H:i'],
            'until' => ['required', 'date_format:H:i'],
            'max' => ['nullable', ...FieldRules::count(1, (int) ChamberSettings::get('max_max'))],
            'minutes' => ['nullable', ...FieldRules::count(1, (int) ChamberSettings::get('minutes_max'))],
            // A sitting begins today at the earliest: what is past is not changed.
            'starts_on' => ['required', ...FieldRules::planDate(), 'after_or_equal:'.$now->toDateString(), 'before_or_equal:'.$now->addYear()->toDateString()],
            'ends_on' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:'.$now->toDateString()],
            'place' => ['nullable', 'uuid'], // which of several chambers (M76.04); asked by Support\Hours
            'sure' => ['nullable', 'boolean'],
        ];
    }

    /** As Hours::write() takes it. @return array<string, mixed> */
    public function values(): array
    {
        return $this->safe()->only(['weekdays', 'from', 'until', 'max', 'minutes', 'starts_on', 'ends_on', 'place']);
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('chamber_hours.fields'));
    }
}
