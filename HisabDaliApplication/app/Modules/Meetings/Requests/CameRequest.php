<?php

namespace App\Modules\Meetings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Meetings\Support\MeetingSettings;
use App\Support\FieldRules;

/** M49.06 A meeting took place: who came, guests, who led it and who wrote the minutes. Added by hand (batch 31). */
class CameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['called_count', 'came_count', 'guests'];
    }

    protected function textFields(): array
    {
        return ['place', 'guests_words', 'chair_words', 'writer_words'];
    }

    public function rules(): array
    {
        return [
            'day' => ['required', ...FieldRules::businessDate()],
            'hour' => ['nullable', 'date_format:H:i'],
            'place' => ['nullable', ...FieldRules::shortText(150)],
            'came' => ['nullable', 'array', 'max:'.MeetingSettings::get('list_max')],
            'came.*' => ['uuid'],
            'all' => ['nullable', 'boolean'],
            'called_count' => ['nullable', ...FieldRules::count(0, 1000000)],
            'came_count' => ['nullable', ...FieldRules::count(0, 1000000)],
            'guests' => ['nullable', ...FieldRules::count(0, 100000)],
            'guests_words' => ['nullable', ...FieldRules::shortText(200)],
            'chair_id' => ['nullable', 'uuid'], 'chair_words' => ['nullable', ...FieldRules::shortText(100)],
            'writer_id' => ['nullable', 'uuid'], 'writer_words' => ['nullable', ...FieldRules::shortText(100)],
        ];
    }

    public function attributes(): array
    {
        return (array) __('meetings.fields');
    }

    public function messages(): array
    {
        return ['day.before_or_equal' => __('meetings.errors.future')];
    }
}
