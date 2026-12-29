<?php

namespace App\Modules\EduBatches\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EduBatches\Support\BatchSettings;
use App\Modules\Operations\Support\ScheduleRules;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/** M74.01 A time of lessons: days of the week, hours, room, teacher, from which day and until when. Written by hand (batch 43). */
class LessonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['from', 'until'];
    }

    protected function textFields(): array
    {
        return ['room'];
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
        $day = [...FieldRules::planDate(), 'before_or_equal:'.$now->addDays((int) BatchSettings::get('ahead_days'))->toDateString(), 'after_or_equal:'.$now->subDays((int) BatchSettings::get('back_days'))->toDateString()];

        return [
            'weekdays' => ['required', 'array', 'max:7'],
            'weekdays.*' => ['string', Rule::in(ScheduleRules::WEEKDAYS)],
            'from' => ['required', 'date_format:H:i'],
            'until' => ['required', 'date_format:H:i'],
            'room' => ['nullable', ...FieldRules::shortText(40)],
            'teacher' => ['nullable', 'uuid'],
            'starts_on' => ['required', ...$day],
            'ends_on' => ['nullable', ...$day],
        ];
    }

    /** As Lessons::write() takes it. @return array<string, mixed> */
    public function values(): array
    {
        return $this->safe()->only(['weekdays', 'from', 'until', 'room', 'teacher', 'starts_on', 'ends_on']);
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('coaching_batches.fields'));
    }
}
