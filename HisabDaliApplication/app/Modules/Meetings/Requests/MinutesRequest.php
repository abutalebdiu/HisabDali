<?php

namespace App\Modules\Meetings\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M49.06 What was said on each point, and points that came up in the meeting. Added by hand (batch 31). */
class MinutesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['points.*', 'more.*.title', 'more.*.words'];
    }

    public function rules(): array
    {
        return [
            'points' => ['nullable', 'array', 'max:60'],
            'points.*' => ['nullable', ...FieldRules::longText(3000)],
            'more' => ['nullable', 'array', 'max:10'],
            'more.*.title' => ['nullable', 'required_with:more.*.words', ...FieldRules::shortText(300)],
            'more.*.words' => ['nullable', ...FieldRules::longText(3000)],
        ];
    }

    public function attributes(): array
    {
        return ['points.*' => __('meetings.fields.words_on'), 'more.*.title' => __('meetings.fields.point'), 'more.*.words' => __('meetings.fields.words_on')];
    }

    /** @return list<array{title: string, words: ?string}> */
    public function more(): array
    {
        return array_values(array_map(fn (array $r) => ['title' => (string) $r['title'], 'words' => $r['words'] ?? null], array_filter((array) $this->validated('more'), fn ($r) => filled($r['title'] ?? null))));
    }
}
