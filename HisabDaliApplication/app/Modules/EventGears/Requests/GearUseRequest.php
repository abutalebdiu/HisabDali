<?php

namespace App\Modules\EventGears\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\GearHires\Requests\GearHireRequest;
use App\Support\FieldRules;

/** M68.05 What goes along to an own event, and what came back. Added by hand (batch 41). */
class GearUseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['gears.*.qty', 'counts.*.broken', 'counts.*.missing'];
    }

    protected function textFields(): array
    {
        return ['gears.*.note', 'short_words'];
    }

    public function rules(): array
    {
        $count = ['nullable', ...FieldRules::count(0, (int) GearSettings::get('qty_max'))];

        return ['gears' => ['nullable', 'array', 'max:'.GearSettings::get('gears_max')], 'gears.*' => ['array'], 'gears.*.qty' => $count, 'gears.*.note' => ['nullable', GearHireRequest::NUMBER, ...FieldRules::shortText(200)], 'short' => ['nullable', 'boolean'], 'short_words' => ['nullable', GearHireRequest::NUMBER, ...FieldRules::shortText(200)],
            'counts' => ['nullable', 'array', 'max:'.GearSettings::get('gears_max')], 'counts.*' => ['array'], 'counts.*.broken' => $count, 'counts.*.missing' => $count];
    }

    public function messages(): array
    {
        return array_fill_keys(['gears.*.note.not_regex', 'short_words.not_regex'], __('event_bookings.errors.number_in_words'));
    }

    public function attributes(): array
    {
        $words = (array) __('event_gears.fields');

        return $words + ['gears.*.qty' => $words['qty'], 'gears.*.note' => $words['note'], 'counts.*.broken' => $words['broken'], 'counts.*.missing' => $words['missing']];
    }
}
