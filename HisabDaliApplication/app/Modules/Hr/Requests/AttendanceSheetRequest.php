<?php

namespace App\Modules\Hr\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Hr\Support\HrSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M79.02 A day's sheet: marks[employee id] = mark; one left empty is not written. Added by hand (batch 18). */
class AttendanceSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => BanglaInput::digits($this->input('day')), 'all_present' => $this->boolean('all_present')]);
    }

    public function rules(): array
    {
        [$min, $max] = (array) HrSettings::get('reason');

        return [
            'day' => ['required', ...FieldRules::businessDate()],
            'section' => ['nullable', 'uuid'],
            'reason' => ['nullable', 'string', 'min:'.$min, 'max:'.$max],
            // "All present": everybody on the page (people) without a mark.
            'all_present' => ['boolean'],
            'people' => ['nullable', 'array', 'max:'.(int) HrSettings::get('sheet_max')],
            'people.*' => ['uuid'],
            'marks' => ['nullable', 'array', 'max:'.(int) HrSettings::get('sheet_max')],
            'marks.*' => ['nullable', ...FieldRules::oneOf(HrAttendance::MARKS)],
        ];
    }

    /** @return array<string, string> employee id => mark */
    public function marks(): array
    {
        $marks = array_filter((array) $this->validated('marks'), fn ($mark, $id) => filled($mark) && \Illuminate\Support\Str::isUuid($id), ARRAY_FILTER_USE_BOTH);

        return $marks + ($this->validated('all_present') ? array_fill_keys((array) $this->validated('people'), 'present') : []);
    }

    public function attributes(): array
    {
        return ['day' => __('hr_attendance.day'), 'reason' => __('hr.fields.reason'), 'marks' => __('hr_attendance.mark'), 'marks.*' => __('hr_attendance.mark')];
    }
}
