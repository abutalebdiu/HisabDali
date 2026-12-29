<?php

namespace App\Modules\EduBatches\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EduBatches\Support\BatchSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M74.01 One day of a lesson (off, or on another day), the last day of a lesson, a day on which the centre is closed: "day" or "last". Written by hand (batch 43). */
class LessonDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['new_from', 'new_until'];
    }

    protected function textFields(): array
    {
        return ['why', 'new_room'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['day', 'last', 'new_day'] as $k) {
            is_string($v = $this->input($k)) && $this->merge([$k => trim((string) BanglaInput::digits($v))]);
        }
    }

    public function rules(): array
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $day = [...FieldRules::planDate(), 'before_or_equal:'.$now->addDays((int) BatchSettings::get('ahead_days'))->toDateString(), 'after_or_equal:'.$now->subDays((int) BatchSettings::get('back_days'))->toDateString()];
        $stop = $this->routeIs('*.lessons.stop', '*.times.stop');
        $moves = $this->input('what') === 'move';

        return [
            'day' => [$stop ? 'nullable' : 'required', ...$day],
            'last' => [$stop ? 'required' : 'nullable', ...$day],
            'why' => ['nullable', ...FieldRules::shortText(120)],
            'what' => ['nullable', 'in:off,move'],
            'new_day' => [$moves ? 'required' : 'nullable', ...$day],
            'new_from' => [$moves ? 'required' : 'nullable', 'date_format:H:i'],
            'new_until' => [$moves ? 'required' : 'nullable', 'date_format:H:i'],
            'new_room' => ['nullable', ...FieldRules::shortText(40)],
        ];
    }

    /** Where the lesson goes, or null when there is none that day. @return ?array{day: string, from: string, until: string, room: ?string} */
    public function moved(): ?array
    {
        return $this->validated('what') === 'move' ? ['day' => $this->validated('new_day'), 'from' => $this->validated('new_from'), 'until' => $this->validated('new_until'), 'room' => $this->validated('new_room')] : null;
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('coaching_batches.fields'));
    }
}
